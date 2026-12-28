<?php

use App\Http\Controllers\BrandAssetController;
use App\Models\Link;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

/** A cache between the server and the visitor may store it (RFC 9111): `public`, or a status it may keep without being told. */
function sharedCacheMayKeep($response): bool
{
    $h = $response->headers;
    foreach (['private', 'no-store', 'no-cache'] as $no) {
        if ($h->hasCacheControlDirective($no)) {
            return false;
        }
    }

    return $h->hasCacheControlDirective('public') || in_array($response->getStatusCode(), [200, 203, 204, 300, 301, 308, 404, 405, 410, 414, 501], true);
}

test('no answer that a shared cache may keep carries a cookie, on any address', function (string $host) {
    $user = User::factory()->create(['email_verified_at' => now()]);
    foreach ([301, 302, 307, 308] as $type) {
        Link::forceCreate(['user_id' => $user->id, 'slug' => "go-{$type}", 'target_url' => 'https://example.com/', 'status' => 'active', 'redirect_type' => $type]);
    }
    $id = (string) Link::first()->id;
    $fill = ['{v}' => BrandAssetController::version(), '{file}' => 'logo.png', '{slug}' => 'go-301', '{link}' => $id, '{format}' => 'png', '{rest}' => 'x'];
    $paths = ['/l/', '/l/go-302', '/l/go-307', '/l/go-308', '/l/nothing-here', '/api/qr-generate?url=https://example.com/', '/api/qr-generate?text=x&data=x'];
    foreach (Route::getRoutes()->getRoutesByMethod()['GET'] as $route) {
        $paths[] = '/'.ltrim(strtr($route->uri(), $fill), '/');
    }
    $kept = 0;
    foreach (array_unique($paths) as $path) {
        foreach ([null, $user] as $who) {
            auth()->forgetGuards();
            $response = ($who ? $this->actingAs($who) : $this)->withoutVite()->withUnencryptedCookie('hop_lang', 'de')->get($host.$path);
            if (sharedCacheMayKeep($response)) {
                $kept++;
                expect($response->headers->getCookies())->toBe([], $host.$path);
            }
        }
    }
    expect($kept)->toBeGreaterThanOrEqual(8);
})->with(['http://localhost', 'https://link.hel.ink']);

test('a permanent short link stays in the browser of its visitor, not in a cache for everybody', function () {
    Link::forceCreate(['user_id' => User::factory()->create()->id, 'slug' => 'kept', 'target_url' => 'https://example.com/', 'status' => 'active', 'redirect_type' => 301]);
    $response = $this->get('/l/kept')->assertStatus(301);
    expect($response->headers->get('Cache-Control'))->toBe('private')->and($response->headers->getCookies())->not->toBe([]);
});

test('files that are the same for everybody start no session', function (string $path) {
    config(['session.driver' => 'database']);
    $this->get($path);
    $this->actingAs(User::factory()->create())->get($path);
    expect(DB::table('sessions')->count())->toBe(0);
})->with(['/sitemap.xml', '/brand/logo.png', '/up', '/health/queue', '/l', '/l/']);

test('pages keep their session', function () {
    $this->withoutVite()->get('/about')->assertOk()->assertCookie(config('session.cookie'));
});
