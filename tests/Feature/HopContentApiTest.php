<?php

namespace Tests\Feature;

use App\Models\AbuseFlag;
use App\Models\AbuseReport;
use App\Models\HopApp;
use App\Models\HopAudit;
use App\Models\IpBan;
use App\Models\Link;
use App\Models\LinkClick;
use App\Models\User;
use App\Support\HopSignature;
use App\Support\ServerErrorAlert;
use Hop\Bio\Models\BioLink;
use Hop\Bio\Models\BioPage;
use Hop\Safety\Models\DomainBlacklist;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

/** The content side of the HOP admin API: links, bio pages, the abuse queue, IP, domains, settings. */
#[Group('bio')]
class HopContentApiTest extends TestCase
{
    private const SECRET = 'imperium-secret-that-is-long-enough-1234';

    protected function setUp(): void
    {
        parent::setUp();
        HopApp::factory()->imperium(self::SECRET)->create();
    }

    private function signed(string $method, string $path, array $body = [], string $actor = '7')
    {
        $json = $body ? json_encode($body) : '';
        $ts = (string) time();
        $nonce = HopSignature::b64(random_bytes(16));
        $sig = HopSignature::b64(hash_hmac('sha256', HopSignature::stringToSign('imperium', $ts, $nonce, $method, $path, $json), self::SECRET, true));

        return $this->call($method, $path, [], [], [], [
            'CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_HOP_APP' => 'imperium', 'HTTP_X_HOP_TIMESTAMP' => $ts, 'HTTP_X_HOP_NONCE' => $nonce,
            'HTTP_X_HOP_ACTOR' => $actor, 'HTTP_X_HOP_SIGNATURE' => $sig,
        ], $json);
    }

    private function act(string $type, int $id, string $action, array $params = [])
    {
        return $this->signed('POST', "/api/hop/content/$type/$id/actions", ['action' => $action, 'reason' => 'test', 'params' => $params]);
    }

    public function test_what_the_control_center_decides_about_a_link_stands_against_its_owner(): void
    {
        $owner = User::factory()->create(['email_verified_at' => now()]);
        $link = Link::create(['slug' => 'decided', 'target_url' => 'https://example.com/a', 'user_id' => $owner->id, 'status' => 'active', 'content_warning' => 'none']);
        $form = ['target_url' => 'https://example.com/a', 'slug' => 'decided'];

        $this->act('link', $link->id, 'disable')->assertOk();
        $this->act('link', $link->id, 'mark_nsfw')->assertOk();
        $this->actingAs($owner)->put(route('links.update', $link), $form + ['status' => 'active', 'content_warning' => 'none'])->assertSessionHasErrors(['status', 'content_warning']);
        $this->actingAs($owner)->postJson(route('links.bulk'), ['action' => 'activate', 'ids' => [$link->id]])->assertJson(['updated' => 0]);
        $this->assertSame(['inactive', 'adult'], [$link->fresh()->status, $link->fresh()->content_warning]);

        $this->act('link', $link->id, 'enable')->assertOk();
        $this->act('link', $link->id, 'unmark_nsfw')->assertOk();
        $this->actingAs($owner)->put(route('links.update', $link), $form + ['status' => 'inactive', 'content_warning' => 'none'])->assertSessionHasNoErrors();
        $this->assertSame(['inactive', 'none'], [$link->fresh()->status, $link->fresh()->content_warning]);

        // a finding that only asked for a look does not switch on what the owner has off
        $flag = AbuseFlag::create(['subject_type' => 'link', 'subject_id' => $link->id, 'score' => 30, 'signals' => ['risky_tld'], 'action' => 'flagged', 'status' => 'open']);
        $this->signed('POST', "/api/hop/reports/flag/{$flag->id}/actions", ['action' => 'restore'])->assertOk()->assertJsonPath('data.status', 'dismissed');
        $this->assertSame('inactive', $link->fresh()->status);
    }

    public function test_manifest_and_content_list(): void
    {
        $u = User::factory()->create(['username' => 'rani']);
        Link::create(['slug' => 'live1', 'target_url' => 'https://example.com/a', 'user_id' => $u->id, 'clicks' => 5]);
        Link::create(['slug' => 'off1', 'target_url' => 'https://example.com/b', 'user_id' => $u->id, 'status' => 'inactive']);
        Link::create(['slug' => 'guest1', 'target_url' => 'https://example.com/c']);
        BioPage::create(['user_id' => $u->id, 'slug' => 'rani', 'title' => 'Rani', 'is_published' => true]);
        BioPage::create(['user_id' => $u->id, 'slug' => 'draft', 'title' => 'Draft', 'is_published' => false]);

        $this->signed('GET', '/api/hop/manifest')->assertOk()->assertJsonPath('data.content_types.0.type', 'link')->assertJsonPath('data.extensions.0', 'ip');
        $this->signed('GET', '/api/hop/content?type=link')->assertOk()->assertJsonPath('page.total', 3)->assertJsonPath('data.0.slug', 'guest1')->assertJsonPath('data.0.owner', null);
        $this->signed('GET', '/api/hop/content?type=link&status=live')->assertOk()->assertJsonPath('page.total', 2)->assertJsonPath('data.0.status', 'live')->assertJsonPath('data.1.owner.username', 'rani');
        $this->signed('GET', '/api/hop/content?type=link&status=disabled')->assertOk()->assertJsonPath('data.0.slug', 'off1')->assertJsonPath('data.0.status', 'disabled');
        $this->signed('GET', '/api/hop/content?type=link&owner=guest')->assertOk()->assertJsonPath('page.total', 1);
        $this->signed('GET', '/api/hop/content?type=link&q=example.com/b')->assertOk()->assertJsonPath('page.total', 1);
        $this->signed('GET', '/api/hop/content?type=bio&status=published')->assertOk()->assertJsonPath('page.total', 1)->assertJsonPath('data.0.slug', 'rani');
        $this->signed('GET', '/api/hop/content?type=nope')->assertStatus(422);
        $this->signed('GET', '/api/hop/content?type=link&limit=1')->assertOk()->assertJsonPath('page.next', (string) Link::where('slug', 'guest1')->first()->id);
    }

    public function test_health_and_statistics_belong_to_links_not_accounts(): void
    {
        Process::fake(['*' => Process::result(output: 'link-version')]);
        User::factory()->count(3)->create();
        Link::create(['slug' => 'stats-live', 'target_url' => 'https://example.com/', 'status' => 'active']);
        Link::create(['slug' => 'stats-off', 'target_url' => 'https://example.com/', 'status' => 'inactive']);
        $this->signed('GET', '/api/hop/health')->assertOk()->assertJsonPath('data.app', 'linkhop')->assertJsonPath('data.version', 'link-version');
        $response = $this->signed('GET', '/api/hop/stats')->assertOk()->assertJsonPath('data.kpi.links', 2)->assertJsonPath('data.kpi.links_live', 1);
        $this->assertArrayNotHasKey('users', $response->json('data.kpi'));
        $this->getJson('/api/hop/stats')->assertNotFound();
        $this->getJson('/api/hop/health')->assertNotFound();
    }

    public function test_statistics_honour_bounded_date_ranges(): void
    {
        $response = $this->signed('GET', '/api/hop/stats?since=2026-01-01&until=2026-01-03')->assertOk();
        $this->assertSame([['2026-01-01', 0], ['2026-01-02', 0], ['2026-01-03', 0]], $response->json('data.series.clicks'));
        $this->signed('GET', '/api/hop/stats?since=2026-01-03&until=2026-01-01')->assertStatus(422);
        $this->signed('GET', '/api/hop/stats?since=2020-01-01&until=2026-01-01')->assertStatus(422);
        $this->signed('GET', '/api/hop/stats?since=invalid')->assertStatus(422);
    }

    public function test_link_actions_and_owner_protection(): void
    {
        $u = User::factory()->create();
        $owner = User::factory()->owner()->create();
        $link = Link::create(['slug' => 'spam', 'target_url' => 'https://bad.example', 'user_id' => $u->id]);
        $ownerLink = Link::create(['slug' => 'boss', 'target_url' => 'https://example.com', 'user_id' => $owner->id]);
        $this->act('link', $link->id, 'disable')->assertOk()->assertJsonPath('data.status', 'disabled');
        $this->assertSame('inactive', $link->fresh()->status);
        AbuseFlag::create(['subject_type' => 'link', 'subject_id' => $link->id, 'user_id' => $u->id, 'score' => 70, 'signals' => [], 'action' => 'disabled', 'status' => 'open', 'summary' => 'x']);
        $this->act('link', $link->id, 'enable')->assertOk()->assertJsonPath('data.status', 'live');
        $this->assertSame('dismissed', AbuseFlag::first()->status, 'enabling dismisses the finding so the scanner leaves it alone');
        $this->act('link', $link->id, 'transfer', ['to' => $owner->id])->assertOk()->assertJsonPath('data.owner.sub', (string) $owner->id);
        $this->act('link', $link->id, 'transfer', ['to' => 999999])->assertStatus(422);
        $this->act('link', $ownerLink->id, 'disable')->assertStatus(403)->assertJsonPath('error', 'owner_protected');
        $this->signed('GET', '/api/hop/content/link/'.$link->id)->assertOk()->assertJsonPath('data.slug', 'spam')->assertJsonPath('data.findings.0.status', 'dismissed');
        $this->act('link', $link->id, 'bogus')->assertStatus(422);
        Link::whereKey($link->id)->update(['user_id' => $u->id]); // the in-memory model still says $u, so update() would be a no-op
        $this->act('link', $link->id, 'delete')->assertOk()->assertJsonPath('data.deleted', true);
        $this->assertDatabaseMissing('links', ['id' => $link->id]);
        $this->signed('GET', '/api/hop/content/link/'.$link->id)->assertStatus(404);
        $this->assertSame(4, HopAudit::where('target_type', 'link')->count()); // disable, enable, transfer, delete; refused actions are not audited
        $this->assertSame('7', HopAudit::first()->actor);
    }

    public function test_moderation_classification_updates_public_gate_and_manifest(): void
    {
        $link = Link::create(['slug' => 'moderated', 'target_url' => 'https://example.com', 'user_id' => User::factory()->create()->id]);
        $actions = $this->signed('GET', '/api/hop/manifest')->assertOk()->json('data.content_types.0.actions');
        foreach (['mark_sensitive' => 'sensitive', 'mark_nsfw' => 'adult', 'unmark_nsfw' => 'none'] as $action => $warning) {
            $this->assertContains($action, $actions);
            $this->act('link', $link->id, $action)->assertOk()->assertJsonPath('data.content_warning', $warning);
            $response = $this->get('/l/moderated');
            if ($warning === 'none') {
                $response->assertRedirect('https://example.com');
            } else {
                $response->assertOk()->assertSee($warning === 'adult' ? 'Age Verification Required' : 'Sensitive Content Warning');
            }
        }
    }

    public function test_bio_actions(): void
    {
        $u = User::factory()->create();
        $p = BioPage::create(['user_id' => $u->id, 'slug' => 'me', 'title' => 'Me', 'is_published' => true]);
        $this->act('bio', $p->id, 'unpublish')->assertOk()->assertJsonPath('data.status', 'draft');
        $this->assertTrue(AbuseFlag::where('subject_type', 'bio_page')->where('subject_id', $p->id)->where('status', 'confirmed')->exists());
        $this->act('bio', $p->id, 'publish')->assertOk()->assertJsonPath('data.status', 'published');
        foreach (['second' => 2, 'first' => 1] as $title => $order) {
            BioLink::create(['bio_page_id' => $p->id, 'title' => $title, 'url' => 'https://example.com/'.$title, 'type' => 'link', 'order' => $order, 'is_active' => true]);
        }
        $page = $this->signed('GET', '/api/hop/content/bio/'.$p->id)->assertOk()->assertJsonPath('data.slug', 'me');
        $this->assertSame(['first', 'second'], array_column($page->json('data.blocks'), 'title'), 'the blocks come in the order of the page');
        $this->act('bio', $p->id, 'delete')->assertOk();
        $this->assertDatabaseMissing('bio_pages', ['id' => $p->id]);
    }

    public function test_reports_queue(): void
    {
        $u = User::factory()->create();
        $link = Link::create(['slug' => 'spam', 'target_url' => 'https://bad.example', 'user_id' => $u->id, 'status' => 'inactive']);
        $r = AbuseReport::create(['slug' => 'spam', 'url' => 'https://hel.ink/spam', 'reason' => 'phishing', 'status' => 'open']);
        $f = AbuseFlag::create(['subject_type' => 'link', 'subject_id' => $link->id, 'user_id' => $u->id, 'score' => 80, 'signals' => [], 'action' => 'disabled', 'status' => 'open', 'summary' => 'phishing words']);
        $res = $this->signed('GET', '/api/hop/reports')->assertOk();
        $kinds = collect($res->json('data'))->pluck('kind')->sort()->values()->all();
        $this->assertSame(['flag', 'report'], $kinds);
        $this->signed('POST', "/api/hop/reports/report/{$r->id}/actions", ['action' => 'investigate'])->assertOk()->assertJsonPath('data.status', 'investigating');
        $this->signed('POST', "/api/hop/reports/report/{$r->id}/actions", ['action' => 'close'])->assertOk()->assertJsonPath('data.status', 'closed');
        $this->signed('POST', "/api/hop/reports/flag/{$f->id}/actions", ['action' => 'restore'])->assertOk()->assertJsonPath('data.status', 'dismissed');
        $this->assertSame('active', $link->fresh()->status, 'restoring a finding re-enables the link');
        $this->signed('GET', '/api/hop/reports?status=open')->assertOk()->assertJsonPath('page.total', 0);
        $this->signed('GET', '/api/hop/reports?status=closed')->assertOk()->assertJsonPath('page.total', 2);
    }

    public function test_a_bio_page_report_is_not_in_the_link_queue_the_link_detail_or_the_open_count(): void
    {
        $u = User::factory()->create();
        $link = Link::create(['slug' => 'same', 'target_url' => 'https://example.com/a', 'user_id' => $u->id]);
        $about = AbuseReport::create(['slug' => 'same', 'url' => 'https://hel.ink/same', 'reason' => 'phishing link', 'status' => 'open']);
        $bio = AbuseReport::create(['slug' => 'same', 'url' => 'https://hel.ink/b/same', 'reason' => 'bad bio page', 'status' => 'open', 'source' => 'biohop']);
        $this->assertSame('linkhop', $about->fresh()->source, 'a report made through LinkHop is a LinkHop report without anyone setting it');

        $ids = fn ($res) => collect($res->json('data'))->where('kind', 'report')->pluck('id')->all();
        $this->assertSame([(string) $about->id], $ids($this->signed('GET', '/api/hop/reports')->assertOk()));
        $this->assertSame([(string) $about->id], $ids($this->signed('GET', '/api/hop/reports?status=open')->assertOk()));
        $this->signed('GET', '/api/hop/stats')->assertOk()->assertJsonPath('data.kpi.open_reports', 1);
        $detail = $this->signed('GET', '/api/hop/content/link/'.$link->id)->assertOk();
        $this->assertSame([(string) $about->id], collect($detail->json('data.reports'))->pluck('id')->all());

        $this->signed('POST', "/api/hop/reports/report/{$about->id}/actions", ['action' => 'close'])->assertOk();
        $this->signed('GET', '/api/hop/stats')->assertOk()->assertJsonPath('data.kpi.open_reports', 0);
        $this->assertSame([(string) $about->id], $ids($this->signed('GET', '/api/hop/reports?status=closed')->assertOk()));
        $this->assertSame('open', $bio->fresh()->status, 'LinkHop never touches the status of a bio page report');
    }

    public function test_a_bio_page_report_cannot_be_acted_on_through_the_link_queue(): void
    {
        $bio = AbuseReport::create(['slug' => 'page', 'url' => 'https://hel.ink/b/page', 'reason' => 'bad bio page', 'status' => 'open', 'source' => 'biohop']);
        $about = AbuseReport::create(['slug' => 'page', 'url' => 'https://hel.ink/page', 'reason' => 'bad link', 'status' => 'open']);

        foreach (['investigate', 'close', 'reopen', 'dismiss', 'resolve'] as $action) {
            $this->signed('POST', "/api/hop/reports/report/{$bio->id}/actions", ['action' => $action])->assertNotFound()->assertJsonPath('error', 'not_found');
        }
        $this->assertSame('open', $bio->fresh()->status, 'the bio page report is untouched');
        $this->assertSame(0, HopAudit::count(), 'and nothing is audited as if it had been handled');

        $this->signed('POST', "/api/hop/reports/report/{$about->id}/actions", ['action' => 'investigate'])->assertOk()->assertJsonPath('data.status', 'investigating');
    }

    public function test_the_report_queue_still_works_before_the_source_migration_has_run(): void
    {
        $r = AbuseReport::create(['slug' => 'spam', 'url' => 'https://hel.ink/spam', 'reason' => 'phishing', 'status' => 'open']);
        Schema::table('abuse_reports', function (Blueprint $table) {
            $table->dropIndex(['source']);
            $table->dropColumn('source');
        });

        $this->assertSame([(string) $r->id], collect($this->signed('GET', '/api/hop/reports')->assertOk()->json('data'))->pluck('id')->all());
        $this->signed('GET', '/api/hop/stats')->assertOk()->assertJsonPath('data.kpi.open_reports', 1);
        $this->signed('GET', '/api/hop/content?type=link')->assertOk();
    }

    public function test_unban_and_a_changed_ban_take_effect_on_the_next_request(): void
    {
        $visit = fn () => $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.50'])->get('/l/nobody-here');

        $this->signed('POST', '/api/hop/x/ip/actions', ['action' => 'ban', 'params' => ['ip' => '203.0.113.50', 'reason' => 'spam']])->assertOk();
        $visit()->assertForbidden(); // the ban is now cached for the middleware
        $this->signed('POST', '/api/hop/x/ip/actions', ['action' => 'unban', 'params' => ['ip' => '203.0.113.50']])->assertOk();
        $this->assertNotSame(403, $visit()->getStatusCode(), 'an unbanned address is let in at once, not when the cache expires');

        $this->signed('POST', '/api/hop/x/ip/actions', ['action' => 'ban', 'params' => ['ip' => '203.0.113.50']])->assertOk();
        $visit()->assertForbidden();
        // lifting it by id forgets the cached ban as well
        $id = IpBan::where('ip_address', '203.0.113.50')->value('id');
        $this->signed('POST', '/api/hop/x/ip/actions', ['action' => 'unban', 'params' => ['id' => $id]])->assertOk();
        $this->assertNotSame(403, $visit()->getStatusCode());
    }

    public function test_the_end_date_of_a_ban_is_checked(): void
    {
        $ban = fn (mixed $until) => $this->signed('POST', '/api/hop/x/ip/actions', ['action' => 'ban', 'params' => ['ip' => '203.0.113.70', 'reason' => 'spam', 'expires_at' => $until]]);

        foreach (['soon-ish', '2027-02-30', ['2027-01-31'], 5] as $wrong) {
            $this->assertStringContainsString('must be a date', $ban($wrong)->assertStatus(422)->assertJsonPath('error', 'bad_params')->json('message'));
        }
        foreach ([now()->subMinute()->toIso8601String(), '2020-01-01', '2038-02-01', '9999-12-31'] as $outside) {
            $this->assertStringContainsString('in the future and before 2038', $ban($outside)->assertStatus(422)->json('message'));
        }
        $this->assertSame(0, IpBan::count());

        // What the control center sends: a day from its date field, or nothing for a ban without an end.
        $day = now()->addDays(3)->format('Y-m-d');
        $ban($day)->assertOk();
        $this->assertSame($day.' 00:00:00', IpBan::first()->expires_at->format('Y-m-d H:i:s'));
        // A time with an offset is the same moment here.
        $ban(now()->addDays(3)->setTime(18, 0)->format('Y-m-d\TH:i:s').'+07:00')->assertOk();
        $this->assertSame($day.' 11:00:00', IpBan::first()->expires_at->format('Y-m-d H:i:s'));
        foreach ([null, ''] as $none) {
            $ban($none)->assertOk();
            $this->assertNull(IpBan::first()->expires_at);
        }
        $ban('2037-12-31')->assertOk();
    }

    public function test_ip_and_domain_extensions(): void
    {
        $this->signed('POST', '/api/hop/x/ip/actions', ['action' => 'ban', 'params' => ['ip' => '203.0.113.9', 'reason' => 'spam']])->assertOk();
        $this->assertTrue(IpBan::where('ip_address', '203.0.113.9')->exists());
        $this->signed('POST', '/api/hop/x/ip/actions', ['action' => 'ban', 'params' => ['ip' => 'not-an-ip']])->assertStatus(422);
        $this->signed('GET', '/api/hop/x/ip')->assertOk()->assertJsonPath('data.bans.0.ip', '203.0.113.9');
        $this->signed('POST', '/api/hop/x/ip/actions', ['action' => 'unban', 'params' => ['ip' => '203.0.113.9']])->assertOk()->assertJsonPath('data.deleted', 1);
        $this->signed('POST', '/api/hop/x/domains/actions', ['action' => 'add', 'params' => ['domain' => 'https://www.Bad.Example/', 'category' => 'phishing']])->assertOk()->assertJsonPath('data.domain', 'bad.example');
        $this->assertTrue(DomainBlacklist::where('domain', 'bad.example')->where('category', 'phishing')->exists());
        $this->signed('GET', '/api/hop/x/domains?q=bad')->assertOk()->assertJsonPath('page.total', 1);
        $this->signed('POST', '/api/hop/x/domains/actions', ['action' => 'remove', 'params' => ['domain' => 'bad.example']])->assertOk()->assertJsonPath('data.deleted', 1);
        $this->signed('GET', '/api/hop/x/queue')->assertOk()->assertJsonPath('data.worker', 'stale');
        $this->assertSame(4, HopAudit::count());
    }

    public function test_settings_get_and_put(): void
    {
        $res = $this->signed('GET', '/api/hop/settings')->assertOk();
        $keys = collect($res->json('data'))->pluck('key')->all();
        $this->assertContains('abuse.threshold_disable', $keys);
        $this->assertContains(ServerErrorAlert::SETTING, $keys);
        $this->assertSame([], array_values(array_filter($keys, fn ($k) => str_starts_with($k, 'seo.'))), 'the retired seo.* settings are not offered');
        $manifest = collect($this->signed('GET', '/api/hop/manifest')->assertOk()->json('data.settings_schema'))->pluck('key')->all();
        $this->assertSame([ServerErrorAlert::SETTING], $manifest);
        $this->signed('PUT', '/api/hop/settings', ['abuse.threshold_disable' => 5, ServerErrorAlert::SETTING => 'owner@example.test'])->assertOk();
        $this->assertSame(60, config('safety.thresholds.disable'), 'read-only keys are ignored');
        $this->assertSame('owner@example.test', ServerErrorAlert::stored());
        $this->signed('PUT', '/api/hop/settings', ['nothing' => 1])->assertStatus(422);
    }

    public function test_an_older_imperium_that_still_sends_seo_keys_gets_no_error_and_nothing_is_stored(): void
    {
        // Only retired keys: answered like a save with nothing to change.
        $res = $this->signed('PUT', '/api/hop/settings', ['seo.site_title' => 'LinkHop test', 'seo.logo' => 'x'])->assertOk();
        $this->assertTrue($res->json('ok'));
        // Mixed with the address: the address is saved, the retired keys are dropped.
        $this->signed('PUT', '/api/hop/settings', ['seo.site_title' => 'LinkHop test', ServerErrorAlert::SETTING => 'ops@example.test'])->assertOk();
        $this->assertSame('ops@example.test', ServerErrorAlert::stored());
        $this->assertSame(0, DB::table('seo_settings')->count(), 'no row is written for the retired keys');
    }

    public function test_needs_admin_client(): void
    {
        HopApp::factory()->notehop()->create();
        $json = '';
        $ts = (string) time();
        $nonce = HopSignature::b64(random_bytes(16));
        $sig = HopSignature::b64(hash_hmac('sha256', HopSignature::stringToSign('notehop', $ts, $nonce, 'GET', '/api/hop/content?type=link', $json), 'notehop-secret-that-is-long-enough-12345', true));
        $this->call('GET', '/api/hop/content?type=link', [], [], [], ['HTTP_ACCEPT' => 'application/json', 'HTTP_X_HOP_APP' => 'notehop',
            'HTTP_X_HOP_TIMESTAMP' => $ts, 'HTTP_X_HOP_NONCE' => $nonce, 'HTTP_X_HOP_SIGNATURE' => $sig])->assertStatus(403);
    }

    public function test_global_analytics_extension(): void
    {
        $u = User::factory()->create();
        $l1 = Link::create(['slug' => 'toplink', 'target_url' => 'https://example.com/top', 'user_id' => $u->id, 'clicks' => 15]);
        $l2 = Link::create(['slug' => 'otherlink', 'target_url' => 'https://example.com/other', 'user_id' => $u->id, 'clicks' => 2]);

        LinkClick::create(['link_id' => $l1->id, 'country' => 'ID', 'country_name' => 'Indonesia', 'referer' => 'https://google.com', 'clicked_at' => now()->subDays(2)]);
        LinkClick::create(['link_id' => $l1->id, 'country' => 'ID', 'country_name' => 'Indonesia', 'referer' => 'https://google.com', 'clicked_at' => now()->subDays(1)]);
        LinkClick::create(['link_id' => $l1->id, 'country' => 'US', 'country_name' => 'United States', 'referer' => 'https://twitter.com', 'clicked_at' => now()->subHours(5)]);

        // Manifest should expose analytics extension
        $this->signed('GET', '/api/hop/manifest')->assertOk()->assertJsonPath('data.extensions', ['ip', 'domains', 'queue', 'analytics', 'guest_digest']);

        $res = $this->signed('GET', '/api/hop/x/analytics');
        $res->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('data.total_links', 2)
            ->assertJsonPath('data.total_clicks', 17)
            ->assertJsonPath('data.clicks_30d', 3)
            ->assertJsonPath('data.countries.0.country', 'ID')
            ->assertJsonPath('data.countries.0.clicks', 2)
            ->assertJsonPath('data.top_links.0.slug', 'toplink');
    }
}
