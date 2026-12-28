<?php

use App\Jobs\QueueHeartbeat;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');
// withoutOverlapping(minutes): how long the lock of a run that died (crash, reboot) may keep the next one away. Without a
// number it is a whole day. Each is longer than a run takes.
Schedule::command('clicks:purge')->daily();
Schedule::command('privacy:prune')->dailyAt('03:15')->withoutOverlapping(60);
Schedule::command('geolite:update')->weeklyOn(1, '02:00');
// A new install has no location database yet; without one, clicks have no country unless Cloudflare is in front.
Schedule::command('geolite:update')->hourlyAt(10)->when(fn () => ! is_file((string) config('services.geolite.city_db')))->withoutOverlapping(60);
// Destinations of live links: a bounded batch per run, the longest-unchecked first (config/shortener.php, monitor).
Schedule::command('links:check-destinations')->hourly()->withoutOverlapping(120);
Schedule::command('queue:health')->everyFifteenMinutes();
Schedule::job(new QueueHeartbeat)->everyTwoMinutes();
// Jobs that were waiting in the queue all HOP apps used to share. The update from such a version
// runs the old update.sh, which does not know this step: so the first minute after the update does it.
Schedule::command('queue:claim')->everyMinute()->withoutOverlapping(10);
// Webhooks: tries that are due, and links that expired; idempotency keys are kept 24 hours.
Schedule::command('webhooks:retry')->everyMinute()->withoutOverlapping(10);
Schedule::command('webhooks:expired')->everyFiveMinutes()->withoutOverlapping(15);
Schedule::command('idempotency:prune')->hourly();
// Abuse/spam sweep: new & edited items hourly (with external reputation lookups),
// full sweep + purge of long-disabled items nightly.
Schedule::command('abuse:scan --since=75m')->hourly()->withoutOverlapping(120);
Schedule::command('abuse:scan --full --purge')->dailyAt('04:30')->withoutOverlapping(360);
// Guest links expire at 00:00 in the guest timezone; delete them right then.
Schedule::command('links:prune-guest')->dailyAt('00:00')->timezone(config('shortener.guest_timezone'))->withoutOverlapping(60);
// The guest link log (caps across days, burst detection) is kept for two weeks.
Schedule::command('links:prune-guest-log')->dailyAt('03:20')->withoutOverlapping(60);
Schedule::command('abuse:feeds')->dailyAt('03:45')->withoutOverlapping(60);
// Guest links of the last day by destination domain, for Imperium (spikes = a kit at work).
Schedule::command('links:guest-digest')->dailyAt('06:00')->withoutOverlapping(60);
// Database + uploads + .env backup (spatie/laravel-backup); needs mysqldump on the server.
Schedule::command('backup:clean')->dailyAt('02:30');
// Also in maintenance mode: the 20-hour maintenance of 2026-11-06 skipped the 2026-11-07 backup, and
// backup:monitor then failed because the newest backup was more than a day old.
Schedule::command('backup:run')->dailyAt('02:45')->evenInMaintenanceMode();
Schedule::command('backup:monitor')->dailyAt('09:00');
