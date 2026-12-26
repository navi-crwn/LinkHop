<?php

namespace App\Console\Commands;

use App\Models\Link;
use App\Support\LinkLimits;
use Illuminate\Console\Command;

/**
 * Links saved before short links were refused as destinations can still point at one of ours, sometimes in a circle
 * (/l/a -> /l/b -> /l/a). They carry a "Points to a short link" chip in the dashboard; this lists them, and with
 * --deactivate switches off the active ones so visitors no longer go round.
 */
class FindLinkLoops extends Command
{
    protected $signature = 'links:find-loops {--deactivate : Switch off the active ones}';

    protected $description = 'List links whose destination is one of our own short links (old redirect loops)';

    public function handle(): int
    {
        $host = (string) parse_url(public_url(''), PHP_URL_HOST);
        $found = 0;
        $switchedOff = 0;
        Link::query()->whereNotNull('target_url')
            ->where('target_url', 'like', '%'.str_replace('www.', '', $host).'%')
            ->chunkById(500, function ($chunk) use (&$found, &$switchedOff) {
                foreach ($chunk as $link) {
                    if (! LinkLimits::pointsAtShortLinks((string) $link->target_url)) {
                        continue;
                    }
                    $found++;
                    $this->line("/l/{$link->slug} -> {$link->target_url} (user {$link->user_id}, {$link->status})");
                    if ($this->option('deactivate') && $link->status === Link::STATUS_ACTIVE) {
                        $link->status = Link::STATUS_INACTIVE;
                        $link->save();
                        $switchedOff++;
                    }
                }
            });
        $this->info($this->option('deactivate')
            ? "{$found} link(s) point at a short link; {$switchedOff} switched off."
            : "{$found} link(s) point at a short link. Run with --deactivate to switch off the active ones.");

        return self::SUCCESS;
    }
}
