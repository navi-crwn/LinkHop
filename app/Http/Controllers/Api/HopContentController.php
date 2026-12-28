<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Jobs\ActivateAtHub;
use App\Models\AbuseFlag;
use App\Models\AbuseReport;
use App\Models\HopApp;
use App\Models\HopAudit;
use App\Models\IpBan;
use App\Models\IpWatchlist;
use App\Models\Link;
use App\Models\LinkClick;
use App\Models\User;
use App\Services\GuestLinkPolicy;
use App\Services\HubAccounts;
use App\Services\LinkService;
use App\Services\TurnstileService;
use App\Support\ClientNetwork;
use App\Support\GuestDigest;
use App\Support\LinkLimits;
use App\Support\LinkModeration;
use App\Support\ServerErrorAlert;
use Carbon\Carbon;
use Hop\Bio\Models\BioLink;
use Hop\Bio\Models\BioPage;
use Hop\Bio\Support\BioUploads;
use Hop\Safety\Models\DomainBlacklist;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Queue;

/**
 * HOP App Protocol, content side of HOP ID / LinkHop: links and bio pages,
 * the abuse queue (reports and scanner findings), IP bans, the domain
 * blacklist and site settings. Only for admin clients (Imperium).
 */
class HopContentController extends Controller
{
    public function __construct(private readonly LinkService $links) {}

    public function health(): JsonResponse
    {
        try {
            DB::select('select 1');
            $db = 'ok';
        } catch (\Throwable) {
            $db = 'error';
        }
        $version = Cache::remember('hop:linkhop:version', 300, function () {
            try {
                $result = Process::path(base_path())->timeout(2)->run(['git', 'rev-parse', '--short', 'HEAD']);

                return $result->successful() ? trim($result->output()) : 'dev';
            } catch (\Throwable) {
                return 'dev';
            }
        });

        return response()->json(['ok' => true, 'data' => ['app' => 'linkhop', 'version' => $version, 'db' => $db]]);
    }

    public function stats(Request $request): JsonResponse
    {
        $now = Carbon::now('UTC');
        $request->validate([
            'since' => ['nullable', 'date_format:Y-m-d'],
            'until' => ['nullable', 'date_format:Y-m-d'],
        ]);
        $until = $request->filled('until') ? Carbon::parse($request->query('until'), 'UTC')->endOfDay() : $now->copy()->endOfDay();
        $since = $request->filled('since') ? Carbon::parse($request->query('since'), 'UTC')->startOfDay() : $until->copy()->subDays(13)->startOfDay();
        if ($since->gt($until) || $since->diffInDays($until) > 366) {
            return $this->fail('bad_range', 'range must be ordered and at most 366 days', 422);
        }
        $counts = LinkClick::query()->selectRaw('DATE(clicked_at) as day, COUNT(*) as n')
            ->whereBetween('clicked_at', [$since, $until])->groupBy('day')->pluck('n', 'day');
        $series = [];
        for ($day = $since->copy(); $day->lte($until); $day->addDay()) {
            $series[] = [$day->toDateString(), (int) ($counts[$day->toDateString()] ?? 0)];
        }

        return response()->json(['ok' => true, 'data' => [
            'kpi' => [
                'links' => Link::count(),
                'links_live' => Link::live()->count(),
                'clicks_today' => LinkClick::where('clicked_at', '>=', $now->copy()->startOfDay())->count(),
                'clicks_30d' => LinkClick::where('clicked_at', '>=', $now->copy()->subDays(30))->count(),
                'open_reports' => AbuseReport::aboutLinks()->where('status', 'open')->count(),
                'open_flags' => AbuseFlag::where('status', 'open')->count(),
                'guest_links_24h' => Link::whereNull('user_id')->where('created_at', '>=', $now->copy()->subDay())->count(),
                'guest_links_pending' => Link::where('safety_status', Link::SAFETY_PENDING)->where('status', Link::STATUS_ACTIVE)->count(),
            ],
            'series' => ['clicks' => $series],
        ]]);
    }

    /** GET /api/hop/manifest: what Imperium can show and do here. */
    public function manifest(): JsonResponse
    {
        return response()->json(['ok' => true, 'data' => [
            'app' => 'linkhop', 'name' => config('app.name'), 'icon' => 'link', 'base_url' => config('app.url'),
            'capabilities' => ['admin_api', 'reports', 'settings', 'search', 'metrics'],
            'content_types' => array_values(array_filter([
                ['type' => 'link', 'label' => 'Links', 'actions' => ['disable', 'enable', 'delete', 'transfer', 'rescan', 'mark_nsfw', 'unmark_nsfw', 'mark_sensitive']],
                bio_enabled() ? ['type' => 'bio', 'label' => 'Bio pages', 'actions' => ['unpublish', 'publish', 'delete', 'transfer']] : null,
            ])),
            'extensions' => ['ip', 'domains', 'queue', 'analytics', 'guest_digest'],
            'settings_schema' => [
                ['key' => ServerErrorAlert::SETTING, 'type' => 'string', 'restart_required' => false],
            ],
        ]]);
    }

    // ---- content -----------------------------------------------------------

    /** GET /api/hop/content?type=link|bio&q=&owner=&status=&cursor=&limit= */
    public function index(Request $request): JsonResponse
    {
        $type = (string) $request->query('type', 'link');
        $limit = min(200, max(1, (int) $request->query('limit', 50)));
        $cursor = (int) $request->query('cursor', 0);
        $q = trim((string) $request->query('q', ''));
        $owner = (string) $request->query('owner', '');
        $status = (string) $request->query('status', '');
        if ($type === 'link') {
            $query = Link::query()->with('user:id,username,name')->orderByDesc('id');
            if ($cursor) {
                $query->where('id', '<', $cursor);
            }
            if ($q !== '') {
                $query->where(fn ($w) => $w->where('slug', 'like', "%{$q}%")->orWhere('target_url', 'like', "%{$q}%"));
            }
            if ($owner === 'guest') {
                $query->whereNull('user_id');
            } elseif ($owner !== '') {
                $query->where('user_id', (int) $owner);
            }
            match ($status) {
                'live' => $query->live(),
                'disabled' => $query->where('status', '!=', Link::STATUS_ACTIVE),
                'expired' => $query->where('status', Link::STATUS_ACTIVE)->ended(),
                'flagged' => $query->whereIn('id', AbuseFlag::where('subject_type', 'link')->where('status', '!=', AbuseFlag::STATUS_DISMISSED)->select('subject_id')),
                default => null,
            };
            $total = (clone $query)->reorder()->count();
            $rows = $query->limit($limit)->get();
            $data = $rows->map(fn (Link $l) => $this->linkRow($l))->all();
        } elseif ($type === 'bio' && bio_enabled()) {
            $query = BioPage::query()->with('user:id,username,name')->orderByDesc('id');
            if ($cursor) {
                $query->where('id', '<', $cursor);
            }
            if ($q !== '') {
                $query->where(fn ($w) => $w->where('slug', 'like', "%{$q}%")->orWhere('title', 'like', "%{$q}%"));
            }
            if ($owner !== '' && $owner !== 'guest') {
                $query->where('user_id', (int) $owner);
            }
            match ($status) {
                'published' => $query->where('is_published', true),
                'draft' => $query->where('is_published', false),
                'adult' => $query->where('is_adult_content', true),
                default => null,
            };
            $total = (clone $query)->reorder()->count();
            $rows = $query->limit($limit)->get();
            $data = $rows->map(fn (BioPage $p) => $this->bioRow($p))->all();
        } else {
            return $this->fail('unknown_type', 'type must be link or bio', 422);
        }
        $next = $rows->count() === $limit ? (string) $rows->last()->id : null;

        return response()->json(['ok' => true, 'data' => $data, 'page' => ['next' => $next, 'total' => $total]]);
    }

    /** GET /api/hop/content/{type}/{id} */
    public function show(string $type, int $id): JsonResponse
    {
        if ($type === 'link') {
            $l = Link::with('user:id,username,name', 'tags:id,name')->find($id);
            if (! $l) {
                return $this->fail('not_found', 'no such link', 404);
            }
            $row = $this->linkRow($l) + [
                'tags' => $l->tags->pluck('name')->all(),
                'password' => (bool) $l->password_hash,
                'redirect_type' => $l->redirect_type,
                'custom_title' => $l->custom_title,
                'safety' => ['status' => $l->safety_status, 'threat' => $l->safety_threat_type, 'scanned_at' => $l->last_safety_scan_at],
                'findings' => $this->flagsFor('link', $l->id),
                'reports' => AbuseReport::aboutLinks()->where('slug', $l->slug)->latest()->limit(20)->get()->map(fn ($r) => $this->reportRow($r))->all(),
                'clicks_30d' => \DB::table('link_clicks')->where('link_id', $l->id)->where('clicked_at', '>=', now()->subDays(30))->count(),
            ];
        } elseif ($type === 'bio' && bio_enabled()) {
            $p = BioPage::with('user:id,username,name')->find($id);
            if (! $p) {
                return $this->fail('not_found', 'no such bio page', 404);
            }
            $row = $this->bioRow($p) + [
                'blocks' => BioLink::where('bio_page_id', $p->id)->orderBy('order')->orderBy('id')->limit(100)->get(['id', 'title', 'url', 'type', 'is_active'])->all(),
                'findings' => $this->flagsFor('bio_page', $p->id),
                'theme' => $p->theme,
                'adult' => (bool) $p->is_adult_content,
                'password' => (bool) $p->password_enabled,
            ];
        } else {
            return $this->fail('unknown_type', 'type must be link or bio', 422);
        }

        return response()->json(['ok' => true, 'data' => $row]);
    }

    /** POST /api/hop/content/{type}/{id}/actions {action, reason, params} */
    public function act(Request $request, string $type, int $id): JsonResponse
    {
        $action = (string) $request->input('action', '');
        $params = (array) $request->input('params', []);
        $audit = $this->auditBase($request, $action, $type, (string) $id, $request->input('reason'));
        $result = [];
        if ($type === 'link') {
            $l = Link::find($id);
            if (! $l) {
                return $this->fail('not_found', 'no such link', 404);
            }
            if ($l->user && $l->user->isOwner() && in_array($action, ['disable', 'delete', 'rescan'], true)) {
                return $this->fail('owner_protected', "The owner's links are not moderated through the API.", 403);
            }
            switch ($action) {
                case 'disable':
                    LinkModeration::hold($l);
                    break;
                case 'enable':
                    LinkModeration::lift($l);
                    break;
                case 'mark_nsfw':
                    LinkModeration::mark($l, Link::WARNING_ADULT);
                    break;
                case 'unmark_nsfw':
                    LinkModeration::unmark($l, Link::WARNING_NONE);
                    break;
                case 'mark_sensitive':
                    LinkModeration::mark($l, Link::WARNING_SENSITIVE);
                    break;
                case 'delete':
                    $l->tags()->detach();
                    $l->delete();
                    $this->links->forgetCache($l);
                    HopAudit::create($audit + ['params' => ['slug' => $l->slug, 'target_url' => $l->target_url]]);

                    return response()->json(['ok' => true, 'data' => ['deleted' => true, 'id' => (string) $id]]);
                case 'transfer':
                    $to = User::find((int) ($params['to'] ?? 0));
                    if (! $to) {
                        return $this->fail('bad_params', 'params.to must be a HOP id', 422);
                    }
                    $l->forceFill(['user_id' => $to->id, 'folder_id' => null])->save();
                    $result = ['to' => (string) $to->id];
                    break;
                case 'rescan':
                    if ($l->status !== Link::STATUS_ACTIVE) {
                        return $this->fail('not_active', 'The link is switched off; only a link that is on is scanned.', 422);
                    }
                    $findings = AbuseFlag::where('subject_type', 'link')->where('subject_id', $l->id)->count();
                    if (Artisan::call('abuse:scan', ['--link' => $l->id]) !== 0) {
                        return $this->fail('scan_failed', 'the link could not be scanned', 422);
                    }
                    $l->refresh();
                    $result = [
                        'found' => AbuseFlag::where('subject_type', 'link')->where('subject_id', $l->id)->count() > $findings,
                        'status' => $l->status,
                    ];
                    break;
                default:
                    return $this->fail('unknown_action', 'disable, enable, delete, transfer or rescan', 422);
            }
            HopAudit::create($audit + ['params' => $result ?: $params]);

            return response()->json(['ok' => true, 'data' => $this->linkRow($l->fresh('user'))]);
        }
        if ($type === 'bio' && bio_enabled()) {
            $p = BioPage::find($id);
            if (! $p) {
                return $this->fail('not_found', 'no such bio page', 404);
            }
            if ($p->user && $p->user->isOwner() && in_array($action, ['unpublish', 'delete'], true)) {
                return $this->fail('owner_protected', "The owner's pages are not moderated through the API.", 403);
            }
            switch ($action) {
                case 'unpublish':
                    $p->forceFill(['is_published' => false])->save();
                    AbuseFlag::firstOrCreate(['subject_type' => 'bio_page', 'subject_id' => $p->id, 'action' => AbuseFlag::ACTION_DISABLED, 'status' => AbuseFlag::STATUS_CONFIRMED],
                        ['user_id' => $p->user_id, 'score' => 100, 'signals' => [], 'summary' => 'Unpublished by an admin']);
                    break;
                case 'publish':
                    $p->forceFill(['is_published' => true])->save();
                    AbuseFlag::where('subject_type', 'bio_page')->where('subject_id', $p->id)->update(['status' => AbuseFlag::STATUS_DISMISSED]);
                    break;
                case 'delete':
                    $files = BioUploads::ofPage($p);
                    $p->delete();
                    BioUploads::deleteUnused($files);
                    HopAudit::create($audit + ['params' => ['slug' => $p->slug, 'title' => $p->title]]);

                    return response()->json(['ok' => true, 'data' => ['deleted' => true, 'id' => (string) $id]]);
                case 'transfer':
                    $to = User::find((int) ($params['to'] ?? 0));
                    if (! $to) {
                        return $this->fail('bad_params', 'params.to must be a HOP id', 422);
                    }
                    $p->forceFill(['user_id' => $to->id])->save();
                    $result = ['to' => (string) $to->id];
                    break;
                default:
                    return $this->fail('unknown_action', 'unpublish, publish, delete or transfer', 422);
            }
            HopAudit::create($audit + ['params' => $result ?: $params]);

            return response()->json(['ok' => true, 'data' => $this->bioRow($p->fresh('user'))]);
        }

        return $this->fail('unknown_type', 'type must be link or bio', 422);
    }

    // ---- reports (abuse queue) ---------------------------------------------

    /** GET /api/hop/reports?status=open|closed&cursor=&limit=: people's reports and the scanner's findings, newest first. */
    public function reports(Request $request): JsonResponse
    {
        $status = (string) $request->query('status', 'open');
        $limit = min(200, max(1, (int) $request->query('limit', 50)));
        $reports = AbuseReport::aboutLinks()->latest('id')
            ->when($status === 'open', fn ($q) => $q->whereIn('status', ['open', 'investigating']))
            ->when($status === 'closed', fn ($q) => $q->where('status', 'closed'))
            ->limit($limit)->get()->map(fn ($r) => $this->reportRow($r));
        $flags = AbuseFlag::query()->with('user:id,username')->latest('id')
            ->when($status === 'open', fn ($q) => $q->where('status', AbuseFlag::STATUS_OPEN))
            ->when($status === 'closed', fn ($q) => $q->where('status', '!=', AbuseFlag::STATUS_OPEN))
            ->limit($limit)->get()->map(fn ($f) => $this->flagRow($f));
        $all = $reports->concat($flags)->sortByDesc('created_at')->values()->take($limit)->all();

        return response()->json(['ok' => true, 'data' => $all, 'page' => ['next' => null, 'total' => count($all)]]);
    }

    /** POST /api/hop/reports/{kind}/{id}/actions: report → investigate|close; flag → confirm|restore. */
    public function reportAct(Request $request, string $kind, int $id): JsonResponse
    {
        $action = (string) $request->input('action', '');
        $audit = $this->auditBase($request, $action, $kind, (string) $id, $request->input('reason'));
        if ($kind === 'report') {
            // a report about a bio page is BioHop's to handle: from here it does not exist
            $r = AbuseReport::aboutLinks()->find($id);
            if (! $r) {
                return $this->fail('not_found', 'no such report', 404);
            }
            $map = ['investigate' => 'investigating', 'close' => 'closed', 'reopen' => 'open', 'dismiss' => 'closed', 'resolve' => 'closed'];
            if (! isset($map[$action])) {
                return $this->fail('unknown_action', 'investigate, close, reopen', 422);
            }
            $r->update(['status' => $map[$action]]);
            HopAudit::create($audit);

            return response()->json(['ok' => true, 'data' => $this->reportRow($r)]);
        }
        if ($kind === 'flag') {
            $f = AbuseFlag::find($id);
            if (! $f) {
                return $this->fail('not_found', 'no such finding', 404);
            }
            if ($action === 'confirm') {
                $f->update(['status' => AbuseFlag::STATUS_CONFIRMED]);
            } elseif ($action === 'restore' || $action === 'dismiss') {
                if ($f->subject_type === 'user' && ! $this->restoreAccount($f, $audit)) {
                    return $this->fail('suspended_by_admin', 'An admin suspended this account, not the scan. Activate it on the page of the account.', 409);
                }
                // A finding that only asked for a look, or a mark, never took a page or a block offline.
                $wasOff = bio_enabled() && in_array($f->action, AbuseFlag::LOCKING, true);
                match ($f->subject_type) {
                    'link' => $this->restoreLink($f),
                    'bio_page' => $wasOff ? BioPage::whereKey($f->subject_id)->update(['is_published' => true]) : null,
                    'bio_link' => $wasOff ? BioLink::whereKey($f->subject_id)->update(['is_active' => true]) : null,
                    default => null,
                };
                $f->update(['status' => AbuseFlag::STATUS_DISMISSED]);
                if ($f->subject_type === 'link' && $link = Link::find($f->subject_id)) {
                    GuestLinkPolicy::release($link);
                }
            } else {
                return $this->fail('unknown_action', 'confirm or restore', 422);
            }
            HopAudit::create($audit);

            return response()->json(['ok' => true, 'data' => $this->flagRow($f->fresh('user'))]);
        }

        return $this->fail('unknown_type', 'kind must be report or flag', 422);
    }

    /**
     * Undo the suspension of the scan. The hub lifts it, as it was the hub that suspended: every app hears of it. When it
     * cannot be asked, the account works here at once and the hub is asked again later. False: an admin suspended it.
     */
    private function restoreAccount(AbuseFlag $flag, array $audit): bool
    {
        $user = User::find($flag->subject_id);
        if (! $user || $flag->status === AbuseFlag::STATUS_DISMISSED) {
            return true;
        }
        $reason = $audit['reason'] ?: 'An admin restored the account: the finding was wrong';
        $answer = app(HubAccounts::class)->activate($user, $reason, $audit['actor']);
        if ($answer === HubAccounts::BY_ADMIN) {
            return false;
        }
        if ($answer !== HubAccounts::DONE) {
            $user->forceFill(['status' => User::STATUS_ACTIVE])->save();
        }
        if ($answer === HubAccounts::UNAVAILABLE) {
            // rescue: without a queue (sync) the job runs, and fails, right here; the restore stands.
            rescue(function () use ($user, $reason) {
                ActivateAtHub::dispatch($user->id, $reason)->delay(now()->addMinutes(10));
            });
        }

        return true;
    }

    /**
     * Undo a finding about a link: a mark comes off, a link that was switched off goes back on. A finding that only
     * asked for a look never switched anything, so a link its owner has off stays off.
     */
    private function restoreLink(AbuseFlag $flag): void
    {
        $link = Link::find($flag->subject_id);
        if ($link && $flag->status !== AbuseFlag::STATUS_DISMISSED) {
            match (true) {
                $flag->action === AbuseFlag::ACTION_MARKED => LinkModeration::unmark($link),
                in_array($flag->action, AbuseFlag::LOCKING, true) => LinkModeration::lift($link, asItIs: false),
                default => null,
            };
        }
    }

    // ---- extensions: ip, domains, queue -----------------------------------------

    /** GET /api/hop/x/ip */
    public function ip(): JsonResponse
    {
        return response()->json(['ok' => true, 'data' => [
            'bans' => IpBan::latest('id')->limit(500)->get()->map(fn ($b) => ['id' => $b->id, 'ip' => $b->ip_address, 'reason' => $b->reason,
                'expires_at' => $b->expires_at?->toIso8601String(), 'created_at' => $b->created_at?->toIso8601String()])->all(),
            'watchlist' => IpWatchlist::with('user:id,username')->latest('last_attempt_at')->limit(200)->get()->map(fn ($w) => ['id' => $w->id, 'ip' => $w->ip_address,
                'user' => $w->user?->username, 'reason' => $w->reason, 'attempts' => $w->attempt_count, 'last_attempt_at' => $w->last_attempt_at])->all(),
        ]]);
    }

    /** POST /api/hop/x/ip/actions {action: ban|unban|unwatch, params: {ip, reason, expires_at, id}} */
    public function ipAct(Request $request): JsonResponse
    {
        $action = (string) $request->input('action', '');
        $p = (array) $request->input('params', []);
        $audit = $this->auditBase($request, 'ip.'.$action, 'ip', (string) ($p['ip'] ?? $p['id'] ?? ''), $request->input('reason'));
        switch ($action) {
            case 'ban':
                $ip = trim((string) ($p['ip'] ?? ''));
                if (! filter_var($ip, FILTER_VALIDATE_IP)) {
                    return $this->fail('bad_params', 'params.ip must be an IP address', 422);
                }
                $until = null;
                if (! blank($p['expires_at'] ?? null)) {
                    if (validator($p, ['expires_at' => 'string|date'])->fails()) {
                        return $this->fail('bad_params', 'params.expires_at must be a date, for example 2027-01-31 or 2027-01-31T18:00:00Z', 422);
                    }
                    // In the zone the column is kept in; the offset of an ISO date would otherwise be dropped.
                    $until = Carbon::parse($p['expires_at'])->setTimezone(config('app.timezone'));
                    if ($until->isPast() || $until->gt(LinkLimits::DATES[1])) {
                        return $this->fail('bad_params', 'params.expires_at must be in the future and before 2038', 422);
                    }
                }
                // The full address is kept, one spelling each: the hub and older apps compare it as it stands. Here it holds for its whole network.
                $ip = ClientNetwork::address($ip);
                $ban = IpBan::updateOrCreate(['ip_address' => $ip], ['reason' => (string) ($p['reason'] ?? $request->input('reason') ?? ''), 'expires_at' => $until]);
                IpBan::forgetCache($ip);
                HopAudit::create($audit + ['params' => $p]);

                return response()->json(['ok' => true, 'data' => ['id' => $ban->id, 'ip' => $ip]]);
            case 'unban':
                // Any ban inside the same network keeps the person out, so lifting one lifts them all.
                $ip = (string) (($p['ip'] ?? '') ?: IpBan::find((int) ($p['id'] ?? 0))?->ip_address);
                $n = ($ip === '' ? new Collection : ClientNetwork::rows(IpBan::query(), $ip))->each(function (IpBan $b) {
                    IpBan::forgetCache($b->ip_address);
                    $b->delete();
                })->count();
                HopAudit::create($audit + ['params' => $p]);

                return response()->json(['ok' => true, 'data' => ['deleted' => $n]]);
            case 'unwatch':
                $ip = (string) (($p['ip'] ?? '') ?: IpWatchlist::find((int) ($p['id'] ?? 0))?->ip_address);
                $n = $ip === '' ? 0 : ClientNetwork::rows(IpWatchlist::query(), $ip)->each->delete()->count();
                HopAudit::create($audit + ['params' => $p]);

                return response()->json(['ok' => true, 'data' => ['deleted' => $n]]);
        }

        return $this->fail('unknown_action', 'ban, unban or unwatch', 422);
    }

    /** GET /api/hop/x/domains */
    public function domains(Request $request): JsonResponse
    {
        $q = trim((string) $request->query('q', ''));
        $rows = DomainBlacklist::query()->when($q !== '', fn ($w) => $w->where('domain', 'like', "%{$q}%"))->latest('id')->limit(500)->get()
            ->map(fn ($d) => ['id' => $d->id, 'domain' => $d->domain, 'match_type' => $d->match_type, 'category' => $d->category, 'notes' => $d->notes, 'created_at' => $d->created_at?->toIso8601String()])->all();

        return response()->json(['ok' => true, 'data' => $rows, 'page' => ['next' => null, 'total' => DomainBlacklist::count()]]);
    }

    /** POST /api/hop/x/domains/actions {action: add|remove, params: {domain, match_type, category, notes, id}} */
    public function domainsAct(Request $request): JsonResponse
    {
        $action = (string) $request->input('action', '');
        $p = (array) $request->input('params', []);
        $audit = $this->auditBase($request, 'domain.'.$action, 'domain', (string) ($p['domain'] ?? $p['id'] ?? ''), $request->input('reason'));
        if ($action === 'add') {
            $domain = strtolower(trim((string) ($p['domain'] ?? '')));
            $domain = preg_replace('#^https?://#', '', $domain);
            $domain = preg_replace('#^www\.#', '', rtrim($domain, '/'));
            if ($domain === '' || ! preg_match('/^[a-z0-9.*-]+\.[a-z]{2,}$/', $domain)) {
                return $this->fail('bad_params', 'params.domain must be a domain', 422);
            }
            $row = DomainBlacklist::updateOrCreate(['domain' => $domain], ['match_type' => in_array($p['match_type'] ?? '', ['exact', 'wildcard'], true) ? $p['match_type'] : 'exact',
                'category' => (string) ($p['category'] ?? 'other'), 'notes' => (string) ($p['notes'] ?? '')]);
            HopAudit::create($audit + ['params' => $p]);

            return response()->json(['ok' => true, 'data' => ['id' => $row->id, 'domain' => $domain]]);
        }
        if ($action === 'remove') {
            $n = DomainBlacklist::where('domain', (string) ($p['domain'] ?? ''))->orWhere('id', (int) ($p['id'] ?? 0))->delete();
            HopAudit::create($audit + ['params' => $p]);

            return response()->json(['ok' => true, 'data' => ['deleted' => $n]]);
        }

        return $this->fail('unknown_action', 'add or remove', 422);
    }

    /** GET /api/hop/x/queue: the job queue's heartbeat and backlog. */
    public function queue(): JsonResponse
    {
        $beat = Cache::get('queue:heartbeat');
        $beatAt = $beat ? Carbon::parse(is_array($beat) ? ($beat['at'] ?? null) : $beat) : null;
        $scan = Cache::get('abuse:scan:last_run');
        $queue = (string) config('queue.connections.'.config('queue.default').'.queue');

        return response()->json(['ok' => true, 'data' => [
            'worker' => $beatAt && $beatAt->gt(now()->subMinutes(10)) ? 'ok' : 'stale',
            'heartbeat_at' => $beatAt?->toIso8601String(),
            // this app's own: the tables are shared with the hub and BioHop
            'pending' => Queue::size(),
            'failed' => DB::table('failed_jobs')->where('queue', $queue)->count(),
            'abuse_scan_at' => is_array($scan) ? ($scan['at'] ?? null) : null,
        ]]);
    }

    /** GET /api/hop/x/analytics: global LinkHop analytics (countries, devices, referrers, top links). */
    public function analytics(): JsonResponse
    {
        $thirtyDaysAgo = now()->subDays(30);

        $topCountries = LinkClick::query()
            ->where('clicked_at', '>=', $thirtyDaysAgo)
            ->whereNotNull('country')
            // A country has one row, also when two address databases write its name differently.
            ->selectRaw('country, MAX(country_name) as country_name, COUNT(*) as clicks')
            ->groupBy('country')
            ->orderByDesc('clicks')
            ->limit(10)
            ->get();

        $topLinks = Link::query()
            ->select('id', 'slug', 'target_url', 'clicks', 'status', 'created_at')
            ->orderByDesc('clicks')
            ->limit(10)
            ->get();

        $totalLinks = Link::count();
        $totalClicks = (int) Link::sum('clicks');
        $clicks30d = LinkClick::query()->where('clicked_at', '>=', $thirtyDaysAgo)->count();

        $topReferrers = LinkClick::query()
            ->where('clicked_at', '>=', $thirtyDaysAgo)
            ->whereNotNull('referer')
            ->where('referer', '!=', '')
            ->selectRaw('referer, COUNT(*) as clicks')
            ->groupBy('referer')
            ->orderByDesc('clicks')
            ->limit(10)
            ->get();

        return response()->json(['ok' => true, 'data' => [
            'total_links' => $totalLinks,
            'total_clicks' => $totalClicks,
            'clicks_30d' => $clicks30d,
            'countries' => $topCountries,
            'top_links' => $topLinks,
            'referrers' => $topReferrers,
        ]]);
    }

    /** GET /api/hop/x/guest-digest: the last daily digest of guest links by domain (links:guest-digest), built now if none was stored. */
    public function guestDigest(GuestDigest $digests): JsonResponse
    {
        return response()->json(['ok' => true, 'data' => $digests->last() ?? $digests->build()]);
    }

    // ---- settings ---------------------------------------------------------------

    /** GET /api/hop/settings: the editable settings (the server-error address) plus read-only facts from .env. */
    public function settings(): JsonResponse
    {
        $rows = [];
        $rows[] = ['key' => ServerErrorAlert::SETTING, 'type' => 'string', 'value' => ServerErrorAlert::recipient(), 'default' => null, 'description' => 'Email for server errors (500), at most one per kind of error per hour. Empty on an own install: no mail', 'restart_required' => false, 'readonly' => false];
        $env = [
            'guest_link_max_days' => config('shortener.guest_max_days'), 'guest_link_idle_days' => config('shortener.guest_idle_days'),
            'retired_slug_days' => config('shortener.retired_slug_days'), 'bio_slug_min_length' => config('bio.slug_min_length'),
            'abuse.threshold_disable' => config('safety.thresholds.disable'), 'abuse.threshold_suspend_user' => config('safety.thresholds.suspend_user'),
            'abuse.register_per_ip_per_hour' => config('safety.register_per_ip_per_hour'),
            'turnstile' => TurnstileService::siteKey() !== null && ! TurnstileService::missing(), 'safe_browsing' => (bool) config('safety.providers.safe_browsing_key'),
            'urlhaus' => (bool) config('safety.providers.urlhaus_auth_key'), 'google_login' => (bool) config('services.google.client_id'),
            'session_lifetime_min' => config('session.lifetime'),
        ];
        foreach ($env as $k => $v) {
            $rows[] = ['key' => $k, 'type' => is_bool($v) ? 'bool' : 'string', 'value' => $v, 'readonly' => true, 'description' => '.env / config', 'restart_required' => true];
        }

        return response()->json(['ok' => true, 'data' => $rows]);
    }

    /**
     * PUT /api/hop/settings {"alerts.server_error_email": "…"}
     * The eight "seo.*" keys Imperium used to send were stored but never read by any page; they are retired. A body
     * that carries only such keys is answered like a save with nothing to change (200, the current settings), so an
     * older Imperium sees no error; they are not stored.
     */
    public function saveSettings(Request $request): JsonResponse
    {
        $all = (array) $request->all();
        $hasAddress = array_key_exists(ServerErrorAlert::SETTING, $all);
        if (! $hasAddress) {
            $retired = array_filter(array_keys($all), fn ($k) => str_starts_with((string) $k, 'seo.'));
            if (! $retired) {
                return $this->fail('bad_params', 'nothing editable in the body', 422);
            }

            return $this->settings();
        }
        $address = $all[ServerErrorAlert::SETTING] ?? '';
        if (! ServerErrorAlert::validAddress($address)) {
            return $this->fail('bad_params', ServerErrorAlert::SETTING.' must be one email address', 422);
        }
        if (! ServerErrorAlert::store(trim($address))) {
            return $this->fail('not_stored', ServerErrorAlert::SETTING.' could not be stored', 500);
        }
        HopAudit::create($this->auditBase($request, 'settings.update', 'settings', 'seo', null) + ['params' => [ServerErrorAlert::SETTING => trim($address)]]);

        return $this->settings();
    }

    // ---- rows -----------------------------------------------------------------------

    private function linkRow(Link $l): array
    {
        $scheduled = $l->status === Link::STATUS_ACTIVE && $l->isNotStarted();
        $live = $l->status === Link::STATUS_ACTIVE && ! $scheduled && (! $l->expires_at || $l->expires_at->isFuture()) && ! $l->isLimitReached();

        return [
            'id' => (string) $l->id, 'type' => 'link', 'title' => $l->custom_title ?: $l->slug, 'slug' => $l->slug, 'target_url' => $l->target_url,
            'owner' => $l->user ? ['sub' => (string) $l->user->id, 'username' => $l->user->username, 'name' => $l->user->name] : null,
            'status' => $live ? 'live' : ($scheduled ? 'scheduled' : ($l->status === Link::STATUS_ACTIVE ? 'expired' : 'disabled')),
            'clicks' => (int) $l->clicks, 'expires_at' => $l->expires_at?->toIso8601String(), 'created_at' => $l->created_at?->toIso8601String(),
            'content_warning' => $l->content_warning ?? 'none',
            'warning_reason' => $l->warning_reason,
            'url' => $l->short_url, 'flags' => array_values(array_filter([
                $l->password_hash ? 'password' : null,
                $l->isAdult() ? 'adult' : ($l->isSensitive() ? 'sensitive' : null),
                $l->safety_status && $l->safety_status !== 'safe' ? 'safety:'.$l->safety_status : null,
            ])),
        ];
    }

    private function bioRow(BioPage $p): array
    {
        return [
            'id' => (string) $p->id, 'type' => 'bio', 'title' => $p->title, 'slug' => $p->slug,
            'owner' => $p->user ? ['sub' => (string) $p->user->id, 'username' => $p->user->username, 'name' => $p->user->name] : null,
            'status' => $p->is_published ? 'published' : 'draft', 'views' => (int) $p->view_count,
            'created_at' => $p->created_at?->toIso8601String(), 'url' => public_url('b/'.$p->slug),
            'flags' => array_values(array_filter([$p->is_adult_content ? 'adult' : null, $p->password_enabled ? 'password' : null, $p->seo_noindex ? 'noindex' : null])),
        ];
    }

    private function reportRow(AbuseReport $r): array
    {
        return ['kind' => 'report', 'id' => (string) $r->id, 'subject' => ['type' => 'link', 'slug' => $r->slug, 'url' => $r->url], 'reason' => $r->reason,
            'reporter' => $r->email, 'status' => $r->status, 'created_at' => $r->created_at?->toIso8601String()];
    }

    private function flagRow(AbuseFlag $f): array
    {
        return ['kind' => 'flag', 'id' => (string) $f->id, 'subject' => ['type' => $f->subject_type, 'id' => (string) $f->subject_id],
            'owner' => $f->user ? ['sub' => (string) $f->user->id, 'username' => $f->user->username] : null,
            'score' => (int) $f->score, 'action' => $f->action, 'summary' => $f->summary, 'status' => $f->status, 'created_at' => $f->created_at?->toIso8601String()];
    }

    private function flagsFor(string $type, int $id): array
    {
        return AbuseFlag::where('subject_type', $type)->where('subject_id', $id)->latest('id')->limit(10)->get()->map(fn ($f) => $this->flagRow($f))->all();
    }

    private function auditBase(Request $request, string $action, string $targetType, string $targetId, mixed $reason): array
    {
        /** @var HopApp $app */
        $app = $request->attributes->get('hop_app');

        return ['actor' => (string) $request->header('X-HOP-Actor', 'system'), 'app_slug' => $app->slug, 'action' => $action,
            'target_type' => $targetType, 'target_id' => $targetId, 'reason' => is_string($reason) ? mb_substr($reason, 0, 500) : null];
    }

    private function fail(string $error, string $message, int $status): JsonResponse
    {
        return response()->json(['ok' => false, 'error' => $error, 'message' => $message], $status);
    }
}
