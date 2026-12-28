<?php

use App\Models\Link;
use App\Models\User;
use App\Support\LinkImport;
use App\Support\LinkLimits;
use Hop\Auth\Models\ApiToken;

const DATE_MESSAGE = 'Choose a date between 2000 and the end of 2037.';

test('a date the database cannot hold is refused with a message, everywhere a link gets one', function (string $date) {
    $user = User::factory()->create(['email_verified_at' => now()]);
    $form = ['target_url' => 'https://example.com', 'status' => 'active'];
    $this->actingAs($user)->post(route('links.store'), $form + ['starts_at' => $date])->assertSessionHasErrors(['starts_at' => DATE_MESSAGE]);
    $link = Link::create(['user_id' => $user->id, 'slug' => 'dated', 'target_url' => 'https://example.com', 'status' => 'active']);
    $this->actingAs($user)->put(route('links.update', $link), $form + ['slug' => 'dated', 'expires_at' => $date])->assertSessionHasErrors(['expires_at' => DATE_MESSAGE]);
    $token = ApiToken::generate($user->id, 'cli')['plain_token'];
    $this->withHeader('Authorization', 'Bearer '.$token)->postJson('/api/shorten', ['url' => 'https://example.com', 'starts_at' => $date])
        ->assertUnprocessable()->assertJsonPath('messages.starts_at.0', DATE_MESSAGE);
    expect(Link::count())->toBe(1);
})->with(['2038-01-01 00:00', '2107-05-01 10:00', '9999-12-31', '0024-03-01T10:00']);

test('the CSV preview marks the row, and the last possible day is fine', function () {
    $user = User::factory()->create();
    $row = fn (string $date) => ['line' => 2, 'destination' => 'https://example.com', 'slug' => '', 'tags' => '', 'folder' => '', 'expires_at' => $date, 'max_clicks' => ''];
    [$late, $last] = LinkImport::check($user, [$row('2150-01-01'), ['line' => 3] + $row('2037-12-31 23:59')]);
    expect($late['status'])->toBe('error')->and($late['problems'])->toContain(DATE_MESSAGE)->and($last['problems'])->toBe([]);
});

test('a link that already has a later date can still be edited', function () {
    $saved = now()->setDate(2060, 1, 1)->setTime(8, 30, 15);
    expect(LinkLimits::dateProblem('2060-01-01T08:30', $saved))->toBeNull()
        ->and(LinkLimits::dateProblem('2060-01-02T08:30', $saved))->toBe(DATE_MESSAGE);
});
