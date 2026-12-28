<?php

namespace App\Console\Commands;

use App\Models\LinkClick;
use Illuminate\Console\Command;

class PurgeOldClicks extends Command
{
    protected $signature = 'clicks:purge';

    protected $description = 'Delete link click logs older than shortener.analytics_days (30); links.clicks keeps the total';

    public function handle(): int
    {
        $count = LinkClick::where('clicked_at', '<', now()->subDays((int) config('shortener.analytics_days')))->delete();
        $this->info("Purged {$count} old click entries.");

        return self::SUCCESS;
    }
}
