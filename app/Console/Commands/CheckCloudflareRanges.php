<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

#[Signature('cloudflare:check-ranges')]
#[Description('Compare the trusted proxy list with the ranges Cloudflare publishes')]
class CheckCloudflareRanges extends Command
{
    /**
     * Where Cloudflare publishes its address ranges.
     *
     * @var list<string>
     */
    private const array SOURCES = [
        'https://www.cloudflare.com/ips-v4',
        'https://www.cloudflare.com/ips-v6',
    ];

    /**
     * Execute the console command.
     *
     * It only reports, and a person updates config/trustedproxy.php. What the
     * API trusts should change through a reviewed commit, not a download.
     */
    public function handle(): int
    {
        $published = $this->publishedRanges();

        if ($published === null) {
            Log::warning('Could not read the Cloudflare ranges, so the trusted proxy list was not checked.');
            $this->warn('Could not read the Cloudflare ranges.');

            return self::FAILURE;
        }

        $trusted = config('trustedproxy.proxies');
        $missing = array_values(array_diff($published, $trusted));
        $outdated = array_values(array_diff($trusted, $published));

        if ($missing === [] && $outdated === []) {
            $this->info('The trusted proxy list matches Cloudflare.');

            return self::SUCCESS;
        }

        Log::error('config/trustedproxy.php no longer matches the ranges Cloudflare publishes.', [
            'missing' => $missing,
            'outdated' => $outdated,
        ]);
        $this->error('Update config/trustedproxy.php. Missing: '.(implode(', ', $missing) ?: 'none').'. Outdated: '.(implode(', ', $outdated) ?: 'none').'.');

        return self::FAILURE;
    }

    /**
     * Download the published ranges. An answer that is not a list of ranges,
     * such as an error page, counts as no answer, so it cannot look like a
     * change at Cloudflare.
     *
     * @return list<string>|null
     */
    private function publishedRanges(): ?array
    {
        $ranges = [];

        foreach (self::SOURCES as $source) {
            try {
                $response = Http::connectTimeout(5)->timeout(10)->get($source);
            } catch (ConnectionException) {
                return null;
            }

            $lines = preg_split('/\s+/', trim($response->body()), flags: PREG_SPLIT_NO_EMPTY);

            if ($response->failed() || $lines === [] || preg_grep('/^[0-9a-f.:]+\/\d+$/i', $lines, PREG_GREP_INVERT) !== []) {
                return null;
            }

            array_push($ranges, ...$lines);
        }

        return $ranges;
    }
}
