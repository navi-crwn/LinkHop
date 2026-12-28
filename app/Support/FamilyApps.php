<?php

namespace App\Support;

use App\Models\HopApp;
use Hop\Ui\Apps;

/**
 * The other HOP apps of a self-hosted install, for the app switcher, the mails and the sign-out chain. Every app adds
 * itself to the hub's `apps` table when it is installed, and LinkHop shares that database, so an app shows up here from
 * then on, in whatever order they were installed. An address in .env (BIOHOP_URL, NOTEHOP_URL, ...) goes before the
 * table; an app with neither is not shown, nor one with <APP>_ENABLED=false. The public hel.ink family has its own list (hop/ui) and does not come here.
 */
final class FamilyApps
{
    private static bool $loaded = false;

    public static function load(): void
    {
        if (self::$loaded || Apps::isProduction()) {
            return;
        }
        self::$loaded = true;
        try {
            $rows = HopApp::registered()->get(['slug', 'name', 'url', 'start_path', 'icon', 'color', 'hidden']);
        } catch (\Throwable) {
            return; // no database yet: only what .env says
        }
        foreach ($rows as $row) {
            if ($row->hidden) {
                // Imperium is for admins: its own item in the sidebar, not a place in the switcher.
                if ($row->slug === 'imperium' && blank(config('hop.control_url'))) {
                    config(['hop.control_url' => $row->url]);
                }

                continue;
            }
            $app = (array) config("hop.apps.{$row->slug}", []);
            if (! ($app['enabled'] ?? true)) {
                continue; // <APP>_ENABLED=false in .env: left out on purpose
            }
            if (filled($app['url'] ?? null) && ! Apps::isHelinkUrl($app['url'])) {
                continue;
            }
            config(["hop.apps.{$row->slug}" => ['name' => $row->name, 'icon' => $row->icon, 'color' => $row->color, ...$app,
                'url' => $row->url, 'start' => $row->start_path, 'enabled' => true]]);
        }
    }

    public static function forget(): void
    {
        self::$loaded = false;
    }
}
