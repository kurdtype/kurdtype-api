<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('admin:grant {login : The email, phone or username of the account} {--revoke : Take admin away instead}')]
#[Description('Make an account an admin, or stop it being one')]
class GrantAdmin extends Command
{
    /**
     * Execute the console command.
     *
     * This is the only way to make an admin. Only a confirmed account can
     * become one, so nobody can claim an address and wait to be promoted.
     */
    public function handle(): int
    {
        $login = trim((string) $this->argument('login'));

        $user = User::query()
            ->where('email', mb_strtolower($login))
            ->orWhere('phone', $login)
            ->orWhere('username', User::normalizeUsername($login))
            ->first();

        if ($user === null) {
            $this->error("No account has the email, phone or username \"{$login}\".");

            return self::FAILURE;
        }

        if (! $this->option('revoke') && ! $user->isVerified()) {
            $this->error("{$user->username} has not confirmed their email or phone yet.");

            return self::FAILURE;
        }

        $user->forceFill(['is_admin' => ! $this->option('revoke')])->save();

        $this->info($this->option('revoke')
            ? "{$user->username} is no longer an admin."
            : "{$user->username} is now an admin.");

        return self::SUCCESS;
    }
}
