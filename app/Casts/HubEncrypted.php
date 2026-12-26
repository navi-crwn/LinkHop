<?php

namespace App\Casts;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Facades\Log;

/**
 * A value in a table this app shares with the hub (HOP ID), encrypted with the hub's APP_KEY.
 * The registry secrets in `apps` are written by the hub, so this app's own APP_KEY cannot read
 * them (every signed /api/hop/* call answered 500 "The MAC is invalid").
 *
 * HOP_HUB_APP_KEY (the hub's APP_KEY, set by install.sh and update.sh) is tried first, then this
 * app's own key (older installs, where both keys are the same). A value neither key can read is
 * treated as missing: the app is "not configured" and the signed request is refused, never a 500.
 */
class HubEncrypted implements CastsAttributes
{
    /** @var array<string, true> keys already logged, so a busy API does not flood the log */
    private static array $warned = [];

    public function get(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        foreach (self::encrypters() as $encrypter) {
            try {
                return $encrypter->decrypt($value, false);
            } catch (DecryptException) {
                // try the next key
            }
        }
        $slug = (string) ($attributes['slug'] ?? '?');
        if (! isset(self::$warned[$slug.':'.$key])) {
            self::$warned[$slug.':'.$key] = true;
            Log::warning("apps.{$key} of '{$slug}' cannot be read with this app's keys: set HOP_HUB_APP_KEY in .env to the hub's APP_KEY.");
        }

        return null;
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if ($value === null) {
            return null;
        }

        return self::encrypters()[0]->encrypt((string) $value, false);
    }

    /** @return list<\Illuminate\Contracts\Encryption\Encrypter> the hub's key first (when set), then this app's. */
    public static function encrypters(): array
    {
        $out = [];
        $hubKey = trim((string) config('hop.hub_app_key'));
        if ($hubKey !== '') {
            $raw = str_starts_with($hubKey, 'base64:') ? base64_decode(substr($hubKey, 7), true) : $hubKey;
            $cipher = (string) config('app.cipher', 'AES-256-CBC');
            if (is_string($raw) && Encrypter::supported($raw, $cipher)) {
                $out[] = new Encrypter($raw, $cipher);
            }
        }
        $out[] = app('encrypter');

        return $out;
    }
}
