<?php

namespace App\Services;

use App\Models\User;
use App\Support\HopSignature;
use Hop\Auth\Ticket;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Asks the hub (HOP ID) to suspend an account, or to lift a suspension the scan asked for: POST
 * {hub}/api/hop/accounts/suspend or /activate, signed with this app's secret. The hub does what an admin's button does:
 * every app is told, and a suspension revokes the API keys. Safe to repeat.
 */
class HubAccounts
{
    /** The hub did it (or it was so already). */
    public const DONE = 'done';

    /** The account holds a role, or is the owner's: the hub refuses. */
    public const PROTECTED = 'protected';

    /** The suspension is an admin's own decision, not the scan's: only an admin lifts it, at the hub. */
    public const BY_ADMIN = 'suspended_by_admin';

    /** The hub has no such account. */
    public const UNKNOWN = 'unknown';

    /** No answer, or a hub that does not have this endpoint yet: ask again later. */
    public const UNAVAILABLE = 'unavailable';

    private const PATH = '/api/hop/accounts/';

    public function suspend(User $user, string $reason): string
    {
        return $this->ask('suspend', $user, $reason, 'system', 'abuse-scan');
    }

    /** $actor: the admin's account id, as Imperium sent it. */
    public function activate(User $user, string $reason, string $actor = 'system'): string
    {
        return $this->ask('activate', $user, $reason, $actor, 'finding-restored');
    }

    private function ask(string $what, User $user, string $reason, string $actor, string $source): string
    {
        $hub = rtrim((string) config('hop.hub_url'), '/');
        $secrets = Ticket::resolveSecrets();
        if ($hub === '' || $secrets === []) {
            return self::UNAVAILABLE;
        }
        $app = (string) config('hop-auth.app', 'linkhop');
        $path = self::PATH.$what;
        $body = (string) json_encode(['sub' => (string) $user->id, 'reason' => $reason, 'source' => $app.':'.$source], JSON_UNESCAPED_SLASHES);
        $ts = (string) time();
        $nonce = HopSignature::b64(random_bytes(16));
        $signature = HopSignature::b64(hash_hmac('sha256', HopSignature::stringToSign($app, $ts, $nonce, 'POST', $path, $body), $secrets[0], true));
        try {
            $response = Http::acceptJson()->withHeaders([
                'X-HOP-App' => $app, 'X-HOP-Timestamp' => $ts, 'X-HOP-Nonce' => $nonce, 'X-HOP-Actor' => $actor, 'X-HOP-Signature' => $signature,
            ])->withBody($body, 'application/json')->timeout(5)->connectTimeout(2)->withoutRedirecting()->post($hub.$path);
        } catch (Throwable $e) {
            Log::info("the hub could not be asked to {$what} an account", ['user_id' => $user->id, 'error' => $e->getMessage()]);

            return self::UNAVAILABLE;
        }
        $error = $response->json('error');
        $answer = match (true) {
            $response->successful() => self::DONE,
            $response->status() === 409 && $error === 'protected_account' => self::PROTECTED,
            $response->status() === 409 && $error === 'suspended_by_admin' => self::BY_ADMIN,
            // A hub without this route answers 404 too, but without an error code; not_configured means it does not know this app.
            $response->status() === 404 && is_string($error) && $error !== 'not_configured' => self::UNKNOWN,
            default => self::UNAVAILABLE,
        };
        if ($answer === self::UNAVAILABLE) {
            Log::info("the hub did not {$what} an account", ['user_id' => $user->id, 'status' => $response->status(), 'error' => $error]);
        }

        return $answer;
    }
}
