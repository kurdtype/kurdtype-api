<?php

namespace App\Services;

use App\Jobs\SendOtpCode;
use App\Models\OtpCode;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use SensitiveParameter;

class OtpService
{
    /**
     * Create a login code for the phone and queue it for sending.
     *
     * Earlier codes for the phone stop working, so only the newest one counts.
     * Only the hash is stored; the queued job carries the code itself.
     *
     * Two first requests for a phone can deadlock, because the update finds no
     * rows to lock and both then insert, so the transaction may retry. The slow
     * hash happens first to keep the transaction short.
     */
    public function issue(string $phone, string $ip): void
    {
        $code = sprintf('%06d', random_int(0, 999999));
        $codeHash = Hash::make($code);

        DB::transaction(function () use ($phone, $ip, $codeHash): void {
            $this->retireCodes($phone);

            OtpCode::query()->create([
                'phone' => $phone,
                'code_hash' => $codeHash,
                'expires_at' => now()->addSeconds(OtpCode::TTL_SECONDS),
                'ip' => $ip,
            ]);
        }, attempts: 3);

        SendOtpCode::dispatch($phone, $code);
    }

    /**
     * Check a code against the phone's newest one.
     *
     * The row stays locked for the whole check, so parallel guesses cannot get
     * past the attempt limit and a code can only succeed once. This returns
     * false instead of throwing, because an exception inside the transaction
     * would roll the attempt count back.
     */
    public function verify(string $phone, #[SensitiveParameter] string $code): bool
    {
        return DB::transaction(function () use ($phone, $code): bool {
            $otpCode = OtpCode::query()
                ->where('phone', $phone)
                ->whereNull('consumed_at')
                ->latest('id')
                ->lockForUpdate()
                ->first();

            if ($otpCode === null
                || $otpCode->expires_at->isPast()
                || $otpCode->attempts >= OtpCode::MAX_ATTEMPTS) {
                return false;
            }

            if (! Hash::check($code, $otpCode->code_hash)) {
                $otpCode->increment('attempts');

                return false;
            }

            $this->retireCodes($phone);

            return true;
        });
    }

    /**
     * Mark every unused code for the phone as consumed.
     */
    private function retireCodes(string $phone): void
    {
        OtpCode::query()
            ->where('phone', $phone)
            ->whereNull('consumed_at')
            ->update(['consumed_at' => now()]);
    }
}
