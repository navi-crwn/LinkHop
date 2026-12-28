<?php

use App\Models\AbuseReport;
use App\Models\Link;
use App\Support\GuestClaim;
use App\Support\OwnAddress;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    Mail::fake();
    config(['app.url' => 'https://link.hel.ink', 'shortener.public_url' => 'https://hel.ink']);
});

function reportedGuestLink(string $slug, string $token = 'token'): Link
{
    return Link::create(['slug' => $slug, 'target_url' => 'https://example.com', 'status' => 'active', 'claim_token_hash' => GuestClaim::hash($token)]);
}

test('an address names a short link of ours, and nothing else', function () {
    reportedGuestLink('Named');
    foreach (['https://hel.ink/l/Named', 'hel.ink/l/Named/', 'https://www.hel.ink/l/Named?utm=1#x', 'https://link.hel.ink/l/Named', 'https://hel.ink/Named'] as $address) {
        expect(OwnAddress::linkName($address))->toBe('Named', $address);
    }
    foreach (['https://example.com/l/Named', 'https://hel.ink/about', 'https://hel.ink/b/named', 'https://hel.ink/', 'https://hel.ink/l/a/b', 'https://hel.ink/l/'.str_repeat('a', 65), 'https://hel.ink.example.com/l/Named'] as $address) {
        expect(OwnAddress::linkName($address))->toBeNull($address);
    }
    // gone already, or never there: still the name the reporter meant
    expect(OwnAddress::linkName('https://hel.ink/l/gone'))->toBe('gone');
});

test('a report is about the link in its address, whatever the form says beside it', function () {
    reportedGuestLink('reported');
    $other = reportedGuestLink('other');
    $send = fn (array $extra) => $this->post('/report-abuse', $extra + ['email' => 'r@example.com', 'reason' => 'This link is a scam page']);
    $send(['url' => 'https://hel.ink/l/reported'])->assertSessionHasNoErrors();
    expect(AbuseReport::sole()->slug)->toBe('reported')->and(GuestClaim::claimable('token')->pluck('slug')->all())->toBe(['other']);

    $send(['url' => 'https://example.com/elsewhere', 'slug' => $other->slug])->assertSessionHasNoErrors();
    expect(AbuseReport::latest('id')->first()->slug)->toBeNull()->and(GuestClaim::claimable('token')->count())->toBe(1);

    $send(['slug' => 'other'])->assertSessionHasErrors('url');
});

test('the links to the form fill in the address', function () {
    reportedGuestLink('seen');
    $address = 'value="https://hel.ink/l/seen"';
    $this->get('/check?url=https://hel.ink/l/seen')->assertOk()->assertSee('report-abuse?url='.urlencode('https://hel.ink/l/seen'), false);
    $this->get('/report-abuse?url='.urlencode('https://hel.ink/l/seen'))->assertOk()->assertSee($address, false)->assertDontSee('name="slug"', false);
    $this->get('/report-abuse?slug=seen')->assertOk()->assertSee($address, false);
    $this->get('/report-abuse?slug='.urlencode('"><b'))->assertOk()->assertSee('name="url" value=""', false);
});

test('open reports from before get the name of their link', function () {
    reportedGuestLink('older');
    $row = fn (array $extra) => AbuseReport::create($extra + ['reason' => 'spam spam spam', 'status' => 'open'])->id;
    $open = $row(['url' => 'https://hel.ink/l/older']);
    $closed = $row(['url' => 'https://hel.ink/l/older', 'status' => 'closed']);
    $bio = $row(['url' => 'https://hel.ink/older', 'source' => 'biohop']);
    $foreign = $row(['url' => 'https://example.com/l/older']);
    (require database_path('migrations/2026_12_28_000202_name_the_link_in_old_reports.php'))->up();
    expect(DB::table('abuse_reports')->orderBy('id')->pluck('slug', 'id')->all())->toBe([$open => 'older', $closed => null, $bio => null, $foreign => null]);
});
