<?php

use App\Http\Middleware\VerifyHubRequest;
use App\Models\Comment;
use App\Models\Link;
use App\Models\LinkClick;
use App\Models\User;
use App\Models\WebhookEndpoint;
use App\Support\VisitorHash;
use Hop\Auth\Models\ApiToken;

/*
| links.clicks and links.last_clicked_at are kept for good; the rows of link_clicks go after 30 days (clicks:purge).
| Every total a member can take out of LinkHop has to come from the first.
*/

function oldLink(User $user, array $attrs = []): Link
{
    $link = Link::create($attrs + ['user_id' => $user->id, 'slug' => 'oldone1', 'target_url' => 'https://example.com/o', 'status' => 'active']);
    $link->forceFill(['clicks' => 42, 'last_clicked_at' => '2026-01-05 10:00:00'])->saveQuietly();
    LinkClick::create(['link_id' => $link->id, 'clicked_at' => now()->subDays(40), 'visitor_hash' => VisitorHash::make('203.0.113.9')]);
    test()->artisan('clicks:purge')->assertSuccessful();
    expect($link->clicks()->count())->toBe(0);

    return $link;
}

/** @return array<string, array<string, string>> the exported rows by short address, with the header as keys */
function exportedRows(User $user, array $form = []): array
{
    $csv = test()->actingAs($user)->post('/settings/export', $form)->assertOk()->streamedContent();
    $lines = array_map(fn ($l) => str_getcsv($l, ',', '"', '\\'), array_filter(explode("\n", trim(str_replace("\xEF\xBB\xBF", '', $csv)))));
    $head = array_shift($lines);

    return collect($lines)->map(fn ($l) => array_combine($head, $l))->keyBy(fn ($r) => basename($r['Short Link']))->all();
}

test('the CSV keeps the total and the last click after the log is emptied, and says what the visitors cover', function () {
    $user = User::factory()->create();
    oldLink($user);

    $row = exportedRows($user)['oldone1'];

    expect($row['Total Clicks'])->toBe('42')
        ->and($row['Last Clicked'])->toBe('2026-01-05 10:00:00')
        ->and($row)->toHaveKey('Unique Visitors (Last 30 Days)')
        ->and($row['Unique Visitors (Last 30 Days)'])->toBe('0');

    foreach (['203.0.113.1', '203.0.113.1', '203.0.113.2'] as $ip) {
        LinkClick::create(['link_id' => Link::sole()->id, 'clicked_at' => now(), 'visitor_hash' => VisitorHash::make($ip)]);
    }
    expect(exportedRows($user)['oldone1']['Unique Visitors (Last 30 Days)'])->toBe('2');
});

test('the filter on clicks and the sorting of the CSV use the total too', function () {
    $user = User::factory()->create();
    oldLink($user);
    Link::create(['user_id' => $user->id, 'slug' => 'fresh01', 'target_url' => 'https://example.com/f', 'status' => 'active']);

    expect(array_keys(exportedRows($user, ['min_clicks' => 10])))->toBe(['oldone1'])
        ->and(array_keys(exportedRows($user, ['sort_by' => 'least_clicked'])))->toBe(['fresh01', 'oldone1'])
        ->and(array_keys(exportedRows($user, ['sort_by' => 'most_clicked'])))->toBe(['oldone1', 'fresh01']);
});

test('GET /api/links/{slug} gives the total', function () {
    $user = User::factory()->create();
    oldLink($user);

    $this->withHeaders(['Authorization' => 'Bearer '.ApiToken::generate($user->id, 'cli', 100, null, ['link:read'])['plain_token']])
        ->getJson('/api/links/oldone1')->assertOk()->assertJsonPath('data.clicks', 42);
});

test('the export through the hub has the total and everything the member set, without secrets', function () {
    config(['hop-auth.secret' => str_repeat('s', 40)]);
    $user = User::factory()->create();
    $link = oldLink($user, [
        'starts_at' => '2026-01-01 00:00:00', 'max_clicks' => 100, 'fallback_url' => 'https://example.com/fb',
        'routing_rules' => [['type' => 'country', 'values' => ['ID'], 'url' => 'https://example.org/id']],
        'ab_variants' => [['url' => 'https://example.com/a', 'weight' => 1], ['url' => 'https://example.com/b', 'weight' => 2]],
        'app_links' => ['mode' => 'auto'], 'custom_title' => 'My card', 'custom_image_url' => 'https://example.com/c.png',
        'content_warning' => 'sensitive', 'warning_reason' => 'Loud', 'qr_fg_color' => '#112233', 'password_hash' => 'the-hash',
    ]);
    Comment::create(['link_id' => $link->id, 'user_id' => $user->id, 'body' => 'Remember this']);
    WebhookEndpoint::create(['user_id' => $user->id, 'url' => 'https://example.com/hook', 'secret' => 'whsec_very_secret', 'events' => ['link.created'], 'is_active' => true]);

    $path = "/internal/accounts/{$user->id}/export";
    $ts = time();
    $res = $this->call('GET', $path, [], [], [], ['HTTP_ACCEPT' => 'application/json', 'HTTP_X_HOP_TIMESTAMP' => (string) $ts,
        'HTTP_X_HOP_SIGNATURE' => VerifyHubRequest::sign(str_repeat('s', 40), $ts, 'GET', $path, '')])->assertOk();

    $res->assertJsonPath('data.links.0.clicks', 42)
        ->assertJsonPath('data.links.0.max_clicks', 100)
        ->assertJsonPath('data.links.0.fallback_url', 'https://example.com/fb')
        ->assertJsonPath('data.links.0.routing_rules.0.url', 'https://example.org/id')
        ->assertJsonPath('data.links.0.ab_variants.1.weight', 2)
        ->assertJsonPath('data.links.0.app_links.mode', 'auto')
        ->assertJsonPath('data.links.0.social_preview.title', 'My card')
        ->assertJsonPath('data.links.0.content_warning', 'sensitive')
        ->assertJsonPath('data.links.0.qr.colour', '#112233')
        ->assertJsonPath('data.links.0.comments.0.text', 'Remember this')
        ->assertJsonPath('data.webhooks.0.url', 'https://example.com/hook');
    expect($res->json('data.links.0.last_clicked_at'))->toStartWith('2026-01-05')
        ->and($res->getContent())->not->toContain('whsec_very_secret')->not->toContain('the-hash');
});
