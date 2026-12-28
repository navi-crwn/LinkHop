<?php

use App\Models\Folder;
use App\Models\Link;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Support\Facades\Route;

test('no page or answer for a signed-in person may be kept by the browser', function () {
    $user = User::factory()->create(['email_verified_at' => now()]);
    $values = [
        'link' => Link::create(['user_id' => $user->id, 'slug' => 'kept-page', 'target_url' => 'https://example.com', 'status' => 'active'])->id,
        'folder' => Folder::create(['user_id' => $user->id, 'name' => 'Folder'])->id,
        'tag' => Tag::create(['user_id' => $user->id, 'name' => 'Tag'])->id,
        'slug' => 'kept-page', 'format' => 'svg', 'v' => 'aaaaaaaa', 'file' => 'logo.png',
    ];
    $checked = 0;
    $kept = [];
    foreach (Route::getRoutes() as $route) {
        // brand images and the sitemap are the same for everybody and know no session (NoCookieInSharedCachesTest)
        if (! in_array('GET', $route->methods()) || str_contains($route->uri(), 'logout') || str_starts_with($route->uri(), 'brand/') || $route->uri() === 'sitemap.xml') {
            continue;
        }
        $path = '/'.preg_replace_callback('/\{(\w+)\??\}/', fn ($m) => (string) ($values[$m[1]] ?? 'x'), $route->uri());
        $response = $this->actingAs($user)->get($path);
        if ($response->getStatusCode() !== 200) {
            continue;
        }
        if (! $response->headers->hasCacheControlDirective('no-store')) {
            $kept[] = $path;
        }
        $checked++;
    }
    expect($kept)->toBe([])->and($checked)->toBeGreaterThan(20);
});
