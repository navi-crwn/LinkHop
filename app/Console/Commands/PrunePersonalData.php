<?php

namespace App\Console\Commands;

use App\Models\AbuseReport;
use App\Models\ActivityLog;
use Hop\Bio\Models\BioClick;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Retention periods promised in the privacy policy (resources/views/marketing/privacy.blade.php).
 * Link click logs are purged by clicks:purge.
 */
class PrunePersonalData extends Command
{
    public const BIO_CLICK_DAYS = 30;

    public const LOGIN_HISTORY_DAYS = 90;

    public const ACTIVITY_LOG_DAYS = 90;

    public const ABUSE_REPORT_IP_DAYS = 30;

    public const CLOSED_ABUSE_REPORT_DAYS = 180;

    protected $signature = 'privacy:prune';

    protected $description = 'Delete visitor and account logs older than the privacy policy allows';

    public function handle(): int
    {
        $counts = [
            'bio clicks' => bio_enabled() ? BioClick::where('clicked_at', '<', now()->subDays(self::BIO_CLICK_DAYS))->delete() : 0,
            'activity entries' => ActivityLog::where('created_at', '<', now()->subDays(self::ACTIVITY_LOG_DAYS))->delete(),
            'closed abuse reports' => AbuseReport::where('status', '!=', 'open')
                ->where('updated_at', '<', now()->subDays(self::CLOSED_ABUSE_REPORT_DAYS))->delete(),
            'abuse reporter IPs' => AbuseReport::whereNotNull('ip_address')
                ->where('created_at', '<', now()->subDays(self::ABUSE_REPORT_IP_DAYS))->update(['ip_address' => null]),
            'daily link counts' => DB::table('link_day_counts')->where('day', '<', today()->subDays(7)->toDateString())->delete(),
        ];
        // The database cache leaves rows that ran out where they are, and some are named after a visitor's address.
        if (config('cache.default') === 'database') {
            $store = config('cache.stores.database');
            $counts['cache rows that ran out'] = DB::connection($store['connection'] ?? null)->table($store['table'] ?? 'cache')
                ->where('expiration', '<=', now()->timestamp)->delete();
        }
        foreach ($counts as $what => $n) {
            $this->info("{$what}: {$n}");
        }

        return self::SUCCESS;
    }
}
