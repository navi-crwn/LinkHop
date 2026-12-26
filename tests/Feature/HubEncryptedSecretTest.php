<?php

namespace Tests\Feature;

use App\Models\HopApp;
use App\Support\HopSignature;
use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The hub writes the registry rows in the shared `apps` table and encrypts their secrets with its own
 * APP_KEY. This app has a different APP_KEY, so it reads them with HOP_HUB_APP_KEY.
 */
class HubEncryptedSecretTest extends TestCase
{
    private const SECRET = 'imperium-secret-that-is-long-enough-1234';

    private string $hubKey;

    protected function setUp(): void
    {
        parent::setUp();
        $raw = Encrypter::generateKey('AES-256-CBC');
        $this->hubKey = 'base64:'.base64_encode($raw);
        // The row as the hub writes it: the secret encrypted with the hub's key, not this app's.
        DB::table('apps')->insert([
            'slug' => 'imperium', 'name' => 'Imperium', 'url' => 'https://imp.example.com', 'callback_path' => '/auth/sso/callback',
            'start_path' => '/login', 'status' => 'active', 'capabilities' => json_encode(['admin_client']), 'hidden' => true,
            'secret' => (new Encrypter($raw, 'AES-256-CBC'))->encrypt(self::SECRET, false),
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function signedManifest()
    {
        $ts = (string) time();
        $nonce = HopSignature::b64(random_bytes(16));
        $sig = HopSignature::b64(hash_hmac('sha256', HopSignature::stringToSign('imperium', $ts, $nonce, 'GET', '/api/hop/manifest', ''), self::SECRET, true));

        return $this->call('GET', '/api/hop/manifest', [], [], [], [
            'HTTP_ACCEPT' => 'application/json', 'HTTP_X_HOP_APP' => 'imperium', 'HTTP_X_HOP_TIMESTAMP' => $ts,
            'HTTP_X_HOP_NONCE' => $nonce, 'HTTP_X_HOP_ACTOR' => '7', 'HTTP_X_HOP_SIGNATURE' => $sig,
        ]);
    }

    public function test_the_manifest_answers_when_the_hubs_key_is_set(): void
    {
        config(['hop.hub_app_key' => $this->hubKey]);

        $this->signedManifest()->assertOk()->assertJsonPath('ok', true);
    }

    public function test_without_the_hubs_key_the_request_is_refused_instead_of_crashing(): void
    {
        config(['hop.hub_app_key' => null]);

        $res = $this->signedManifest();
        $this->assertNotSame(500, $res->getStatusCode());
        $res->assertJsonPath('ok', false);
        $this->assertNull(HopApp::query()->where('slug', 'imperium')->first()->secret);
    }

    public function test_a_secret_written_here_is_readable_by_the_hub(): void
    {
        config(['hop.hub_app_key' => $this->hubKey]);
        $app = HopApp::query()->where('slug', 'imperium')->first();
        $app->update(['secret' => 'another-secret-that-is-long-enough-5678']);

        $stored = DB::table('apps')->where('slug', 'imperium')->value('secret');
        $raw = base64_decode(substr($this->hubKey, 7));
        $this->assertSame('another-secret-that-is-long-enough-5678', (new Encrypter($raw, 'AES-256-CBC'))->decrypt($stored, false));
    }

    public function test_rows_encrypted_with_this_apps_own_key_still_work(): void
    {
        config(['hop.hub_app_key' => $this->hubKey]);
        DB::table('apps')->where('slug', 'imperium')->update(['secret' => encrypt(self::SECRET, false)]);

        $this->signedManifest()->assertOk();
    }
}
