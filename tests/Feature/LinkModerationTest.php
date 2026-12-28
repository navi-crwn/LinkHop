<?php

use App\Models\AbuseFlag;
use App\Models\Link;
use App\Models\LinkFlagScope;
use App\Models\RetiredSlug;
use App\Models\User;
use App\Support\LinkModeration;
use Hop\Auth\Models\ApiToken;
use Illuminate\Support\Facades\DB;

/*
| What an admin or the scan switches off or marks stands against the owner: no form, bulk action or API call undoes it.
| The owner reads why and where to ask for a review. What the owner switched off themselves stays theirs.
*/

function moderatedLink(array $extra = []): array
{
    $owner = User::factory()->create(['email_verified_at' => now()]);
    $link = Link::create($extra + ['user_id' => $owner->id, 'slug' => 'mine', 'target_url' => 'https://example.com', 'status' => 'active', 'content_warning' => 'none']);

    return [$owner, $link];
}

function linkForm(Link $link, array $change = []): array
{
    return $change + ['target_url' => $link->target_url, 'slug' => $link->slug, 'status' => $link->status, 'content_warning' => $link->content_warning];
}

function anAdmin(): User
{
    config(['auth.superadmin_email' => 'boss@example.com']);

    return User::factory()->create(['email' => 'boss@example.com']);
}

test('a link an admin switched off stays off for its owner, in the form and in bulk', function () {
    [$owner, $link] = moderatedLink();
    LinkModeration::hold($link);

    $this->actingAs($owner)->put(route('links.update', $link), linkForm($link, ['status' => 'active']))->assertSessionHasErrors('status');
    $this->actingAs($owner)->postJson(route('links.bulk'), ['action' => 'activate', 'ids' => [$link->id]])->assertJson(['updated' => 0, 'locked' => 1]);
    expect($link->fresh()->status)->toBe('inactive');
    // the rest of the link can still be changed
    $this->actingAs($owner)->put(route('links.update', $link), linkForm($link->fresh(), ['target_url' => 'https://example.org']))->assertSessionHasNoErrors();
    expect($link->fresh()->target_url)->toBe('https://example.org')->and($link->fresh()->status)->toBe('inactive');

    LinkModeration::lift($link->fresh());
    expect($link->fresh()->status)->toBe('active');
    $this->actingAs($owner)->put(route('links.update', $link), linkForm($link->fresh(), ['status' => 'inactive']))->assertSessionHasNoErrors();
    $this->actingAs($owner)->put(route('links.update', $link), linkForm($link->fresh(), ['status' => 'active']))->assertSessionHasNoErrors();
    expect($link->fresh()->status)->toBe('active');
});

test('the owner reads why the link is off and where to ask for a review', function () {
    [$owner, $link] = moderatedLink();
    $this->actingAs($owner)->get(route('links.show', $link))->assertDontSee('data-moderation-notice', false);
    LinkModeration::hold($link);
    foreach ([route('links.show', $link), route('links.edit', $link)] as $page) {
        $this->actingAs($owner)->get($page)->assertOk()->assertSee('Switched off by moderation on')
            ->assertSee('A moderator switched it off because it goes against the rules.')->assertSee('Ask for a review');
    }
    $this->actingAs($owner)->get(route('links.index'))->assertSee('Switched off by moderation');
    $this->actingAs($owner)->get(route('links.edit', $link).'?lang=id')->assertSee('Minta peninjauan');
    // a server of its own, without a hub to send the question to
    config(['hop.hub_url' => '']);
    $this->actingAs($owner)->get(route('links.show', $link))->assertOk()->assertSee('href="'.route('pages.contact').'" target="_blank"', false);
});

test('a link its owner switched off stays the owner\'s, also after an admin looked at it', function () {
    [$owner, $link] = moderatedLink(['status' => 'inactive']);
    $this->actingAs($owner)->put(route('links.update', $link), linkForm($link, ['status' => 'active']))->assertSessionHasNoErrors();
    $this->actingAs($owner)->put(route('links.update', $link), linkForm($link->fresh(), ['status' => 'inactive']))->assertSessionHasNoErrors();

    LinkModeration::hold($link->fresh());
    LinkModeration::lift($link->fresh());
    expect($link->fresh()->status)->toBe('inactive')->and(AbuseFlag::locks('link', $link->id))->toBeFalse();
});

test('a warning an admin set can be made stronger by the owner, not weaker', function () {
    [$owner, $link] = moderatedLink();
    LinkModeration::mark($link, 'sensitive');
    $save = fn (string $warning) => $this->actingAs($owner)->put(route('links.update', $link), linkForm($link->fresh(), ['content_warning' => $warning]));

    $save('none')->assertSessionHasErrors('content_warning');
    $save('adult')->assertSessionHasNoErrors();
    $save('sensitive')->assertSessionHasNoErrors();
    expect($link->fresh()->content_warning)->toBe('sensitive');
    $this->actingAs($owner)->get(route('links.edit', $link))->assertSee('A moderator marked this link as sensitive content.')->assertSee('not a weaker one');

    LinkModeration::unmark($link->fresh());
    expect($link->fresh()->content_warning)->toBe('none');
    $save('sensitive')->assertSessionHasNoErrors();
    $save('none')->assertSessionHasNoErrors();
});

test('deleting or renaming a moderated link does not free its name', function () {
    [$owner, $link] = moderatedLink();
    LinkModeration::hold($link);
    $this->actingAs($owner)->put(route('links.update', $link), linkForm($link->fresh(), ['slug' => 'other-name']))->assertSessionHasNoErrors();
    expect(RetiredSlug::isBlocked('mine'))->toBeTrue();
    $this->actingAs($owner)->delete(route('links.destroy', $link));
    expect(RetiredSlug::isBlocked('other-name'))->toBeTrue();
    $this->actingAs($owner)->post(route('links.store'), ['target_url' => 'https://example.com', 'slug' => 'mine', 'status' => 'active'])->assertSessionHasErrors('slug');

    [$second, $marked] = moderatedLink(['slug' => 'marked']);
    LinkModeration::mark($marked, 'adult');
    $token = ApiToken::generate($second->id, 'cli')['plain_token'];
    $this->withHeader('Authorization', 'Bearer '.$token)->deleteJson('/api/links/marked')->assertOk();
    $this->withHeader('Authorization', 'Bearer '.$token)->postJson('/api/shorten', ['url' => 'https://example.com', 'alias' => 'marked'])->assertUnprocessable();
});

test('an admin on a member\'s link in LinkHop acts as a moderator', function () {
    [$owner, $link] = moderatedLink();
    $admin = anAdmin();
    $this->actingAs($admin)->put(route('links.update', $link), linkForm($link, ['status' => 'inactive', 'content_warning' => 'adult']))->assertSessionHasNoErrors();
    $this->actingAs($owner)->put(route('links.update', $link), linkForm($link->fresh(), ['status' => 'active']))->assertSessionHasErrors('status');
    $this->actingAs($owner)->put(route('links.update', $link), linkForm($link->fresh(), ['content_warning' => 'none']))->assertSessionHasErrors('content_warning');

    $this->actingAs($admin)->put(route('links.update', $link), linkForm($link->fresh(), ['status' => 'active', 'content_warning' => 'none']))->assertSessionHasNoErrors();
    expect($link->fresh()->status)->toBe('active')->and(LinkModeration::stands($link))->toBeFalse();
    $this->actingAs($owner)->put(route('links.update', $link), linkForm($link->fresh(), ['status' => 'inactive']))->assertSessionHasNoErrors();
    expect(LinkModeration::stands($link))->toBeFalse();
});

test('an admin\'s own link is an ordinary link', function () {
    $admin = anAdmin();
    $link = Link::create(['user_id' => $admin->id, 'slug' => 'bosslink', 'target_url' => 'https://example.com', 'status' => 'active', 'content_warning' => 'none']);
    $this->actingAs($admin)->put(route('links.update', $link), linkForm($link, ['status' => 'inactive', 'content_warning' => 'adult']))->assertSessionHasNoErrors();
    expect(LinkModeration::stands($link))->toBeFalse();
});

test('the purge never takes a link an admin switched off', function () {
    [, $held] = moderatedLink();
    LinkModeration::hold($held);
    $scanned = Link::create(['user_id' => $held->user_id, 'slug' => 'scanned', 'target_url' => 'https://example.com', 'status' => 'inactive']);
    AbuseFlag::create(['subject_type' => 'link', 'subject_id' => $scanned->id, 'score' => 90, 'signals' => ['phishing'], 'action' => 'disabled', 'status' => 'open']);
    DB::table('abuse_flags')->update(['created_at' => now()->subDays(90)]);
    $this->artisan('abuse:scan', ['--full' => true, '--purge' => true])->assertSuccessful();
    expect($held->fresh())->not->toBeNull()->and($scanned->fresh())->toBeNull();
});

test('links admins switched off or marked before this are held, unless their owner changed them since', function () {
    $audit = fn (Link $link, string ...$actions) => collect($actions)->each(fn ($action) => DB::table('hop_audit')->insert([
        'actor' => '7', 'app_slug' => 'imperium', 'action' => $action, 'target_type' => 'link', 'target_id' => (string) $link->id]));
    [, $off] = moderatedLink(['slug' => 'off', 'status' => 'inactive']);
    [, $back] = moderatedLink(['slug' => 'back', 'status' => 'inactive']);
    [, $on] = moderatedLink(['slug' => 'on']);
    [, $adult] = moderatedLink(['slug' => 'adult', 'content_warning' => 'adult']);
    [, $lowered] = moderatedLink(['slug' => 'lowered']);
    $audit($off, 'disable');
    $audit($back, 'disable', 'enable');
    $audit($on, 'disable');
    $audit($adult, 'mark_nsfw');
    $audit($lowered, 'mark_nsfw');
    $migration = require database_path('migrations/2026_12_28_000104_hold_links_admins_disabled_before.php');
    $migration->up();
    $migration->up();

    expect(collect([$off, $back, $on])->map(fn ($l) => AbuseFlag::locks('link', $l->id))->all())->toBe([true, false, false])
        ->and(LinkModeration::markLevel($adult->id))->toBe('adult')->and(LinkModeration::markLevel($lowered->id))->toBe('none')
        ->and($on->fresh()->status)->toBe('active');
    $migration->down();
    expect(AbuseFlag::count())->toBe(0)->and(LinkFlagScope::count())->toBe(0);
});
