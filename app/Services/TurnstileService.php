<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class TurnstileService
{
    /** The public key for the widget, or null when the forms go without one. */
    public static function siteKey(): ?string
    {
        return config('services.turnstile.enabled') ? (config('services.turnstile.site_key') ?: null) : null;
    }

    /** Nobody can pass: the check is on, but a key it needs is missing. The forms say so instead of refusing without a word. */
    public static function missing(): bool
    {
        if (! config('services.turnstile.enabled')) {
            return false;
        }

        return config('services.turnstile.secret') ? self::siteKey() === null : app()->isProduction();
    }

    /** What a form says after a refusal. */
    public static function message(): string
    {
        return self::missing()
            ? __('This form cannot be sent yet: the check against bots is switched on, but its keys are missing. If you run this site, set TURNSTILE_SITE_KEY and TURNSTILE_SECRET_KEY in .env, or TURNSTILE_ENABLED=false to go without the check.')
            : __('Security verification failed. Please try again.');
    }

    public function verify(mixed $token, ?string $ip = null): bool
    {
        if (! config('services.turnstile.enabled')) {
            return true; // switched off on purpose; the rate limits of each form stay
        }
        $secret = config('services.turnstile.secret');
        if (! $secret) {
            // Unconfigured: allowed while developing, refused in production so a
            // missing key never silently disables bot protection.
            if (app()->isProduction()) {
                Log::critical('TURNSTILE_SECRET_KEY is not set; rejecting protected form submissions.');

                return false;
            }

            return true;
        }
        if (! is_string($token) || blank($token)) {
            return false;
        }
        try {
            $response = Http::asForm()->timeout(5)->post('https://challenges.cloudflare.com/turnstile/v0/siteverify', [
                'secret' => $secret,
                'response' => $token,
                'remoteip' => $ip, // real visitor IP (TrustProxies trusts Cloudflare)
            ]);
        } catch (\Throwable $e) {
            Log::warning('Turnstile verification failed', ['error' => $e->getMessage()]);

            return false;
        }

        return $response->ok() && (bool) data_get($response->json(), 'success', false);
    }
}
