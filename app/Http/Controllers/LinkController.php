<?php

namespace App\Http\Controllers;

use App\Http\Requests\ManageLinkRequest;
use App\Models\ActivityLog;
use App\Models\Folder;
use App\Models\Link;
use App\Models\LinkClick;
use App\Models\RetiredSlug;
use App\Services\LinkService;
use App\Services\PinnedFetch;
use App\Services\QuotaService;
use App\Services\UserAgentService;
use App\Support\ClickInsights;
use App\Support\DashboardStats;
use App\Support\DeepLinks;
use App\Support\EncryptedNoteLink;
use App\Support\FamilyAnnouncements;
use App\Support\LinkModeration;
use App\Support\LinkRouting;
use App\Support\QrPng;
use App\Support\Reminders;
use App\Support\RemoteUrl;
use App\Support\WhatsAppRotator;
use Hop\Safety\UrlGuard;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use SimpleSoftwareIO\QrCode\Facades\QrCode;

class LinkController extends Controller
{
    use HandlesSlugs;

    public function __construct(
        private readonly QuotaService $quotas,
        private readonly LinkService $links
    ) {
        $this->middleware('quota')->only('store');
    }

    public function myLinks(Request $request)
    {
        $user = $request->user();
        $linksQuery = $user->links()->with(['folder', 'tags']);
        if ($search = trim($this->textInput($request, 'q'))) {
            $linksQuery->where(function ($q) use ($search) {
                $q->where('slug', 'like', "%{$search}%")
                    ->orWhere('target_url', 'like', "%{$search}%")
                    ->orWhere('custom_title', 'like', "%{$search}%");
            });
        }
        if ($folderId = $request->integer('folder')) {
            $linksQuery->where('folder_id', $folderId);
        }
        if ($tagId = $request->integer('tag')) {
            $linksQuery->whereHas('tags', function ($query) use ($tagId) {
                $query->where('tags.id', $tagId);
            });
        }
        $sort = $this->textInput($request, 'sort') ?: 'created_desc';
        switch ($sort) {
            case 'created_asc':
                $linksQuery->oldest();
                break;
            case 'created_desc':
                $linksQuery->latest();
                break;
            case 'clicks_desc':
                $linksQuery->orderByDesc('clicks');
                break;
            case 'clicks_asc':
                $linksQuery->orderBy('clicks');
                break;
            case 'slug_asc':
                $linksQuery->orderBy('slug');
                break;
            case 'slug_desc':
                $linksQuery->orderByDesc('slug');
                break;
            default:
                $linksQuery->latest();
        }
        $links = $linksQuery->paginate(20)->withQueryString();

        return view('links-index', [
            'links' => $links,
            'folders' => $user->folders()->orderBy('name')->get(),
            'tags' => $user->tags()->orderBy('name')->get(),
            'filters' => [
                'q' => $this->textInput($request, 'q'),
                'folder' => $request->integer('folder'),
                'tag' => $request->integer('tag'),
                'sort' => $sort,
            ],
            'sparks' => DashboardStats::sparklines($links->pluck('id')->all()),
            'moderated' => LinkModeration::reasonsFor($links->pluck('id')),
        ]);
    }

    public function index(Request $request)
    {
        $user = $request->user();
        $linksQuery = $user->links()->with(['folder', 'tags']);
        if ($search = trim($this->textInput($request, 'q'))) {
            $linksQuery->where(function ($q) use ($search) {
                $q->where('slug', 'like', "%{$search}%")
                    ->orWhere('target_url', 'like', "%{$search}%");
            });
        }
        if ($folderId = $request->integer('folder')) {
            $linksQuery->where('folder_id', $folderId);
        }
        if ($tagId = $request->integer('tag')) {
            $linksQuery->whereHas('tags', function ($query) use ($tagId) {
                $query->where('tags.id', $tagId);
            });
        }
        $sort = $this->textInput($request, 'sort') ?: 'created_desc';
        switch ($sort) {
            case 'created_asc':
                $linksQuery->oldest();
                break;
            case 'created_desc':
                $linksQuery->latest();
                break;
            case 'clicks_desc':
                $linksQuery->orderByDesc('clicks');
                break;
            case 'clicks_asc':
                $linksQuery->orderBy('clicks');
                break;
            case 'slug_asc':
                $linksQuery->orderBy('slug');
                break;
            case 'slug_desc':
                $linksQuery->orderByDesc('slug');
                break;
            default:
                $linksQuery->latest();
        }
        $links = $linksQuery->paginate(12)->withQueryString();
        $limits = config('limits.user');
        $todayCount = $this->quotas->createdToday($user->id);
        $latestLinks = $user->links()->latest()->limit(5)->get();
        $topLinks = $user->links()->orderByDesc('clicks')->limit(5)->get();
        $topCountry = LinkClick::query()
            ->whereHas('link', fn ($q) => $q->where('user_id', $user->id))
            ->select('country', DB::raw('COUNT(*) as total'))
            ->groupBy('country')
            ->orderByDesc('total')
            ->first();
        $stats = [
            'total_links' => $user->links()->count(),
            'total_clicks' => $user->links()->sum('clicks'),
            // Links a visitor can still open: switched on, not expired, not out of clicks, already started.
            'active_links' => $user->links()->live()->count(),
        ];
        $quota = [
            'daily' => [
                'used' => $todayCount,
                'limit' => $limits['max_links_per_day'],
            ],
            'active' => [
                // The cap counts switched-on links (QuotaService), whatever their state, so the meter does the same.
                'used' => $user->links()->where('status', Link::STATUS_ACTIVE)->count(),
                'limit' => $limits['max_active_links'],
            ],
        ];
        if (bio_enabled()) {
            $quota['bio'] = ['used' => $user->bioPages()->count(), 'limit' => (int) config('bio.max_pages', 3)];
        }
        $data = [
            'links' => $links,
            'stats' => $stats,
            'recentLink' => session('shortlink') ?? $user->links()->latest()->first(),
            'folders' => $user->folders()->orderBy('name')->get(),
            'tags' => $user->tags()->orderBy('name')->get(),
            'filters' => [
                'q' => $this->textInput($request, 'q'),
                'folder' => $request->integer('folder'),
                'tag' => $request->integer('tag'),
                'sort' => $this->textInput($request, 'sort') ?: 'created_desc',
            ],
            'latestLinks' => $latestLinks,
            'topLinks' => $topLinks,
            'quota' => $quota,
            'topCountry' => $topCountry,
            'highlightLatest' => $latestLinks->first(),
            'highlightTop' => $topLinks->first(),
            'week' => DashboardStats::week($user),
            'sparks' => DashboardStats::sparklines($topLinks->pluck('id')->merge($latestLinks->pluck('id'))->unique()->values()->all()),
            'checklist' => $checklist = DashboardStats::checklist($user),
            // Reminder cards: gone for good once their task is done, away for a week after "Hide" (App\Support\Reminders).
            'showChecklist' => $checklist['done'] < count($checklist['items']) && ! Reminders::hidden($user, 'checklist'),
            // The hub's family announcement (App\Support\FamilyAnnouncements): at most one card.
            'announcement' => FamilyAnnouncements::card($user),
        ];

        return view('dashboard', $data);
    }

    /**
     * The old full-page form. There is one create form, the panel on My links: this address opens it, so bookmarks,
     * the palette and the setup checklist land in the same place. Errors from a post still reach the panel's page.
     */
    public function create(Request $request)
    {
        $request->session()->reflash();

        return redirect()->to(route('links.index').'?create='.(in_array($request->query('create'), ['qr', 'deeplink'], true) ? $request->query('create') : '1'));
    }

    public function store(ManageLinkRequest $request)
    {
        if (! $this->quotas->checkUserLimits($request->user()->id)) {
            if ($request->wantsJson()) {
                return response()->json(['error' => __('Daily link quota reached. Try again tomorrow.')], 429);
            }

            return back()->withErrors(['target_url' => __('Daily link quota reached. Try again tomorrow.')]);
        }
        $data = $request->validated();
        // A rotator stands for its numbers, not for one address: the duplicate warning is for plain links.
        if (empty($data['wa_mode']) && $duplicate = $this->duplicateWarning($request, $data['target_url'])) {
            return $request->wantsJson()
                ? response()->json(['error' => $duplicate['message'], 'duplicate' => ['slug' => $duplicate['slug'], 'short_url' => $duplicate['short_url']]], 409)
                : back()->withInput()->withErrors(['target_url' => $duplicate['message']]);
        }
        // The default folder is for a request that says nothing about folders (an older client). A form that sends
        // an empty folder asked for none.
        if (empty($data['folder_id']) && ! $request->exists('folder_id')) {
            $defaultFolder = Folder::where('user_id', $request->user()->id)
                ->where('is_default', true)
                ->first();
            if ($defaultFolder) {
                $data['folder_id'] = $defaultFolder->id;
            }
        }
        // checked again together with the insert, so two requests cannot both take the last slot
        $link = $this->quotas->createWithinLimits($request->user()->id, fn () => $request->user()->links()->create($this->mapPayload($data)));
        if (! $link) {
            if ($request->wantsJson()) {
                return response()->json(['error' => __('Daily link quota reached. Try again tomorrow.')], 429);
            }

            return back()->withInput()->withErrors(['target_url' => __('Daily link quota reached. Try again tomorrow.')]);
        }
        $this->syncRelations($link, $request);
        if ($request->input('generate_qr', true)) {
            $this->links->generateQr($link);
        }
        $this->links->forgetCache($link);
        $link = $link->fresh();
        ActivityLog::log('created', 'Link', $link->id, "Created link: {$link->slug} → ".EncryptedNoteLink::withoutFragment($link->target_url));
        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'link' => [
                    'short_url' => $link->short_url,
                    'target_url' => $link->target_url,
                    'slug' => $link->slug,
                    'id' => $link->id,
                    'qr_code_url' => $link->qr_code_path ? Storage::disk('public')->url($link->qr_code_path).'?t='.time() : null,
                ],
                'message' => 'Link created successfully!',
            ]);
        }

        return redirect()
            ->route('dashboard')
            ->with('shortlink', $link)
            ->with('status', __('Link created successfully.'));
    }

    public function edit(Link $link)
    {
        $this->authorizeLink($link);

        return view('link-edit', [
            'link' => $link->load('tags'),
            'folders' => $link->user->folders()->orderBy('name')->get(),
            'tags' => $link->user->tags()->orderBy('name')->get(),
        ]);
    }

    public function update(ManageLinkRequest $request, Link $link)
    {
        $this->authorizeLink($link);
        $data = $request->validated();
        $before = $link->getAttributes();
        $originalSlug = $link->slug;
        $originalTags = $link->tags->pluck('id')->toArray();
        $this->saveChanges($request, $link, $this->mapPayload($data, $link));
        $this->syncRelations($link, $request);
        if ($originalSlug !== $link->slug) {
            $this->links->generateQr($link);
            $this->links->forgetCacheBySlug($originalSlug);
            // Links to the old name are still out there: nobody else may take it over for a while. The name of a link
            // under moderation is held for its owner too, or it would be a way around the decision.
            if ($link->user_id !== null && strcasecmp($originalSlug, $link->slug) !== 0) {
                RetiredSlug::hold($originalSlug, LinkModeration::stands($link) ? null : (int) $link->user_id);
            }
        }
        $changes = $this->describeChanges($before, $link);
        $newTags = $link->fresh()->tags->pluck('id')->toArray();
        if ($originalTags != $newTags) {
            $changes[] = 'tags updated';
        }
        $this->links->forgetCache($link);
        if (! empty($changes)) {
            $this->logLink($link, 'updated', "Updated link {$link->slug}: ".implode(', ', $changes));
        }

        return redirect()->route('links.show', $link)->with('status', __('Link updated.'));
    }

    /** Save the form, under the rules for whoever sent it: the owner within the active-link cap, an admin as a moderator. */
    private function saveChanges(ManageLinkRequest $request, Link $link, array $payload): void
    {
        $wasOn = $link->status === Link::STATUS_ACTIVE;
        $warning = $link->content_warning ?? Link::WARNING_NONE;
        $on = $payload['status'] === Link::STATUS_ACTIVE;
        if (! $request->moderates()) {
            if ($on && ! $wasOn && $link->user_id) {
                $this->quotas->activateWithinLimits((int) $link->user_id, fn (int $room) => $room > 0
                    ? $link->update($payload) : throw ValidationException::withMessages(['status' => $this->quotas->activeMessage()]));
            } else {
                $link->update($payload);
            }

            return;
        }
        // What an admin switches off or marks here stands against the owner, as it does from the control center.
        $link->update($payload);
        if ($on !== $wasOn) {
            $on ? LinkModeration::dismissFindings($link) : LinkModeration::hold($link, true);
        }
        if ($payload['content_warning'] !== $warning) {
            $payload['content_warning'] === Link::WARNING_NONE
                ? LinkModeration::unmark($link, Link::WARNING_NONE) : LinkModeration::mark($link, $payload['content_warning'], $warning);
        }
    }

    /**
     * What an edit changed, for the activity log: every field a person can set on the edit form, old → new, never a
     * password or a note key. $before is the row as it was (getAttributes()), $link the saved model.
     *
     * @return array<int, string>
     */
    protected function describeChanges(array $before, Link $link): array
    {
        $after = $link->getAttributes();
        $show = fn ($value, string $empty = 'none'): string => blank($value) ? $empty : (string) $value;
        $folderName = function ($id) {
            return blank($id) ? 'none' : (Folder::whereKey($id)->value('name') ?? "#{$id}");
        };
        $address = fn ($url) => $show(EncryptedNoteLink::withoutFragment((string) $url));
        $same = fn ($a, $b) => (string) $a === (string) $b || json_encode($a) === json_encode($b);
        $fields = [
            'slug' => ['slug', $show],
            'target_url' => ['destination', $address],
            'status' => ['status', $show],
            'redirect_type' => ['redirect type', $show],
            'folder_id' => ['folder', $folderName],
            'custom_title' => ['title', fn ($v) => $show(Str::limit((string) $v, 60), 'none')],
            'expires_at' => ['expires', fn ($v) => $show($v, 'never')],
            'starts_at' => ['starts', fn ($v) => $show($v, 'at once')],
            'max_clicks' => ['click limit', fn ($v) => $show($v, 'none')],
            'fallback_url' => ['fallback', $address],
            'content_warning' => ['content warning', fn ($v) => $show($v, 'none')],
        ];
        $changes = [];
        foreach ($fields as $column => [$label, $format]) {
            if (array_key_exists($column, $after) && ! $same($before[$column] ?? null, $after[$column])) {
                $changes[] = "{$label}: ".$format($before[$column] ?? null).' → '.$format($after[$column]);
            }
        }
        $summaries = [
            'warning_reason' => 'warning reason updated',
            'custom_description' => 'social preview updated',
            'custom_image_url' => 'social preview updated',
            'routing_rules' => 'routing rules updated',
            'ab_variants' => 'A/B split updated',
            'app_links' => 'app links updated',
        ];
        foreach ($summaries as $column => $summary) {
            if (array_key_exists($column, $after) && ! $same($before[$column] ?? null, $after[$column]) && ! in_array($summary, $changes, true)) {
                $changes[] = $summary;
            }
        }
        $hadPassword = filled($before['password_hash'] ?? null);
        $hasPassword = filled($after['password_hash'] ?? null);
        if ($hadPassword !== $hasPassword) {
            $changes[] = $hasPassword ? 'password set' : 'password removed';
        } elseif ($hasPassword && ($before['password_hash'] ?? null) !== $after['password_hash']) {
            $changes[] = 'password changed';
        }

        return $changes;
    }

    public function destroy(Link $link)
    {
        $this->authorizeLink($link);
        $slug = $link->slug;
        $linkId = $link->id;
        if ($link->qr_code_path) {
            Storage::disk('public')->delete($link->qr_code_path);
        }
        $link->tags()->detach();
        $link->comments()->delete();
        $moderated = LinkModeration::stands($link);
        $link->delete();
        // Taken down by an admin, the name is free again; deleted by its owner, it is held for them, or for everybody
        // when the link was under moderation.
        if ($link->user_id !== null && (int) $link->user_id === (int) auth()->id()) {
            RetiredSlug::hold($slug, $moderated ? null : (int) $link->user_id);
        }
        $this->links->forgetCache($link);
        $this->logLink($link, 'deleted', "Deleted link: {$slug}", $linkId);
        // Handle AJAX requests
        if (request()->ajax() || request()->wantsJson()) {
            return response()->json(['success' => true, 'message' => __('Link deleted.')]);
        }

        return redirect()->back()->with('status', __('Link deleted.'));
    }

    public function show(Link $link)
    {
        $this->authorizeLink($link);
        $days = config('shortener.analytics_days', 30);
        $startDate = Carbon::now()->subDays($days);
        $dailyClicks = LinkClick::query()
            ->where('link_id', $link->id)
            ->where('clicked_at', '>=', $startDate)
            ->selectRaw('DATE(clicked_at) as day, COUNT(*) as total')
            ->groupBy('day')
            ->orderBy('day')
            ->pluck('total', 'day')
            ->toArray();
        $clicksQuery = LinkClick::where('link_id', $link->id)->where('clicked_at', '>=', $startDate);
        $countries = $clicksQuery->clone()
            ->whereNotNull('country')
            ->selectRaw('country, COUNT(*) as total')
            ->groupBy('country')
            ->orderByDesc('total')
            ->limit(10)
            ->get();
        $cities = $clicksQuery->clone()
            ->whereNotNull('city')
            ->selectRaw('city, country, COUNT(*) as total')
            ->groupBy('city', 'country')
            ->orderByDesc('total')
            ->limit(10)
            ->get();
        $isps = $clicksQuery->clone()
            ->whereNotNull('isp')
            ->selectRaw('isp, COUNT(*) as total')
            ->groupBy('isp')
            ->orderByDesc('total')
            ->limit(8)
            ->get();
        $proxyCount = $clicksQuery->clone()->where('is_proxy', true)->count();
        $totalClicks = $clicksQuery->clone()->count();
        $proxyPercentage = $totalClicks > 0 ? round(($proxyCount / $totalClicks) * 100, 1) : 0;
        $devices = $clicksQuery->clone()
            ->selectRaw('CASE WHEN user_agent LIKE "%Mobile%" THEN "Mobile" ELSE "Desktop" END as device, COUNT(*) as total')
            ->groupBy('device')
            ->pluck('total', 'device')
            ->toArray();
        $userAgentService = app(UserAgentService::class);
        $clicksForAgents = $clicksQuery->clone()->whereNotNull('user_agent')->take(500)->get();
        $browserStats = [];
        $osStats = [];
        foreach ($clicksForAgents as $click) {
            $parsed = $userAgentService->parse($click->user_agent);
            if (! empty($parsed['browser'])) {
                $browser = $parsed['browser'];
                $browserStats[$browser] = ($browserStats[$browser] ?? 0) + 1;
            }
            if (! empty($parsed['os'])) {
                $os = $parsed['os'];
                $osStats[$os] = ($osStats[$os] ?? 0) + 1;
            }
        }
        arsort($browserStats);
        arsort($osStats);
        $browserStats = array_slice($browserStats, 0, 6, true);
        $osStats = array_slice($osStats, 0, 6, true);
        $referers = $clicksQuery->clone()
            ->selectRaw('COALESCE(referer, "(direct)") as referer, COUNT(*) as total')
            ->groupBy('referer')
            ->orderByDesc('total')
            ->limit(8)
            ->pluck('total', 'referer');

        return view('link-show', [
            'link' => $link->load('tags', 'folder'),
            'dailyClicks' => $dailyClicks,
            'rangeInDays' => $days,
            'recentClicks' => LinkClick::where('link_id', $link->id)
                ->latest('clicked_at')
                ->limit(50)
                ->get(),
            'comments' => $link->comments()->latest()->with('user')->get(),
            'countries' => $countries,
            'cities' => $cities,
            'isps' => $isps,
            'proxyCount' => $proxyCount,
            'proxyPercentage' => $proxyPercentage,
            'devices' => $devices,
            'browserStats' => $browserStats,
            'osStats' => $osStats,
            'referers' => $referers,
            'totalClicks' => $totalClicks,
            'insights' => ClickInsights::summarize($clicksQuery->clone()),
        ]);
    }

    /**
     * The activity log entry for a change to a link. When an admin changes a member's link, the member's own log gets
     * the entry too, with who did it: the change is never invisible to the owner.
     */
    private function logLink(Link $link, string $action, string $description, ?int $id = null): void
    {
        ActivityLog::log($action, 'Link', $id ?? $link->id, $description);
        $actor = auth()->user();
        if ($actor && $link->user_id && (int) $link->user_id !== (int) $actor->id) {
            ActivityLog::logFor((int) $link->user_id, $action, 'Link', $id ?? $link->id, $description.' (by an admin: '.$actor->email.')');
        }
    }

    protected function authorizeLink(Link $link): void
    {
        // Admins may fix or neutralise any user's link (abuse that slipped past the scanners).
        abort_unless(auth()->id() === $link->user_id || auth()->user()?->isAdmin(), 403);
    }

    public function downloadQr(Link $link, string $format = 'png')
    {
        $this->authorizeLink($link);
        if (! in_array($format, ['png', 'svg', 'jpg'])) {
            abort(400, 'Invalid format');
        }
        $fgColor = $this->hexToRgb($link->qr_fg_color ?? '#000000');
        $bgColor = $this->hexToRgb($link->qr_bg_color ?? '#ffffff');
        if ($format === 'svg') {
            $qrCode = QrCode::format('svg')
                ->size(512)
                ->margin(2)
                ->errorCorrection('H')
                ->backgroundColor($bgColor['r'], $bgColor['g'], $bgColor['b'])
                ->color($fgColor['r'], $fgColor['g'], $fgColor['b'])
                ->generate($link->qr_url);
        } else {
            // QrPng draws with GD when imagick is missing, so PNG and JPG work on every server.
            $qrCode = QrPng::render($link->qr_url, 512, array_values($fgColor), array_values($bgColor), 2);
            if (filled($link->qr_logo_url)) {
                $qrCode = $this->links->overlayLogo($qrCode, $link->qr_logo_url);
            }
            if ($format === 'jpg') {
                $image = imagecreatefromstring($qrCode);
                ob_start();
                imagejpeg($image, null, 92);
                $qrCode = (string) ob_get_clean();
            }
        }
        $mimeTypes = [
            'png' => 'image/png',
            'svg' => 'image/svg+xml',
            'jpg' => 'image/jpeg',
        ];

        return response($qrCode)
            ->header('Content-Type', $mimeTypes[$format])
            ->header('Content-Disposition', "attachment; filename=\"{$link->slug}-qr.{$format}\"");
    }

    /** The QR colours from the link's page, and taking the logo off: saved on the link, so every download (and the stored PNG) uses them. */
    public function updateQr(Request $request, Link $link)
    {
        $this->authorizeLink($link);
        $data = $request->validate([
            'qr_fg_color' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'qr_bg_color' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'remove_logo' => ['nullable', 'boolean'],
        ], [
            'qr_fg_color.regex' => __('Enter a colour as six hex digits, like #1e40af.'),
            'qr_bg_color.regex' => __('Enter a colour as six hex digits, like #ffffff.'),
        ]);
        $before = [$link->qr_fg_color ?: '#000000', $link->qr_bg_color ?: '#ffffff'];
        $link->forceFill(['qr_fg_color' => strtolower($data['qr_fg_color']), 'qr_bg_color' => strtolower($data['qr_bg_color'])]);
        $logoGone = filled($link->qr_logo_url) && ! empty($data['remove_logo']);
        if ($logoGone) {
            $link->qr_logo_url = null;
        }
        $link->save();
        $this->links->generateQr($link);
        if ($before !== [$link->qr_fg_color, $link->qr_bg_color]) {
            $this->logLink($link, 'updated', "Updated link {$link->slug}: QR colours {$before[0]}/{$before[1]} → {$link->qr_fg_color}/{$link->qr_bg_color}");
        }
        if ($logoGone) {
            $this->logLink($link, 'updated', "Updated link {$link->slug}: QR logo removed");
        }

        return redirect()->route('links.show', $link)->with('status', __('QR code colours saved.'));
    }

    protected function hexToRgb(string $hex): array
    {
        $hex = ltrim($hex, '#');

        return [
            'r' => hexdec(substr($hex, 0, 2)),
            'g' => hexdec(substr($hex, 2, 2)),
            'b' => hexdec(substr($hex, 4, 2)),
        ];
    }

    /**
     * The same address twice is usually a slip: the first time it is met, say so and remember that it was said;
     * sending the very same form again is the answer "yes, another one".
     *
     * @return array{message: string, slug: string, short_url: string}|null
     */
    protected function duplicateWarning(Request $request, string $targetUrl): ?array
    {
        $normalized = Link::normalizeUrl($targetUrl);
        $host = (string) parse_url($normalized, PHP_URL_HOST);
        if ($host === '') {
            return null;
        }
        // Narrow by host in the database (the case of the host does not matter), then compare the whole address.
        $mine = $request->user()->links()
            ->where('target_url', 'like', '%'.addcslashes($host, '%_\\').'%')
            ->latest()->limit(300)->get()
            ->first(fn (Link $l) => Link::normalizeUrl($l->target_url) === $normalized);
        $mark = sha1($request->user()->id.'|'.$normalized);
        if (! $mine || $request->session()->pull('duplicate_ok') === $mark) {
            return null;
        }
        $request->session()->put('duplicate_ok', $mark);

        return [
            'message' => __('You already have a link to this address: :slug. Submit the form again to make another one.', ['slug' => '/l/'.$mine->slug]),
            'slug' => $mine->slug,
            'short_url' => $mine->short_url,
        ];
    }

    protected function mapPayload(array $data, ?Link $link = null): array
    {
        $targetUrl = $data['target_url'];
        if (! preg_match('/^https?:\/\//i', $targetUrl)) {
            $targetUrl = 'https://'.$targetUrl;
        }
        $payload = [
            'target_url' => $targetUrl,
            'status' => $data['status'],
            'slug' => $this->prepareSlug($data['slug'] ?? null, $link, auth()->id()),
            'folder_id' => blank($data['folder_id'] ?? null) ? null : $data['folder_id'],
            'redirect_type' => $data['redirect_type'] ?? '302',
            'content_warning' => $data['content_warning'] ?? $link?->content_warning ?? 'none',
            'warning_reason' => array_key_exists('warning_reason', $data) ? $data['warning_reason'] : $link?->warning_reason,
            'custom_title' => $data['custom_title'] ?? null,
            'custom_description' => blank($data['custom_description'] ?? null) ? null : $data['custom_description'],
            'custom_image_url' => blank($data['custom_image_url'] ?? null) ? null : $data['custom_image_url'],
            'expires_at' => blank($data['expires_at'] ?? null) ? null : $data['expires_at'],
            'max_clicks' => blank($data['max_clicks'] ?? null) ? null : (int) $data['max_clicks'],
            'starts_at' => blank($data['starts_at'] ?? null) ? null : $data['starts_at'],
            'fallback_url' => blank($data['fallback_url'] ?? null) ? null : $data['fallback_url'],
            ...LinkRouting::columns($data),
            ...DeepLinks::columns($data),
            ...WhatsAppRotator::columns($data, $link),
            // The edit form has no QR fields (the colours are on the link's own page): what it does not send stays.
            'qr_fg_color' => $data['qr_fg_color'] ?? $link?->qr_fg_color ?? '#000000',
            'qr_bg_color' => $data['qr_bg_color'] ?? $link?->qr_bg_color ?? '#ffffff',
            'qr_logo_url' => array_key_exists('qr_logo_url', $data) ? ($data['qr_logo_url'] ?: null) : $link?->qr_logo_url,
        ];
        // A rotator decides the destination by itself: rules, the split and the app opener would never be reached.
        if ($payload['wa_mode'] !== null) {
            $payload['routing_rules'] = null;
            $payload['ab_variants'] = null;
            $payload['app_links'] = null;
        }
        $password = $data['password'] ?? null;
        $removePassword = (bool) ($data['remove_password'] ?? false);
        if ($removePassword) {
            $payload['password_hash'] = null;
        } elseif (filled($password)) {
            $payload['password_hash'] = Hash::make($password);
        } elseif ($link) {
            $payload['password_hash'] = $link->password_hash;
        } else {
            $payload['password_hash'] = null;
        }

        return $payload;
    }

    protected function syncRelations(Link $link, ManageLinkRequest $request): void
    {
        $link->tags()->sync($request->input('tags', []));
        if ($request->filled('comment')) {
            $link->comments()->create([
                'body' => $request->input('comment'),
                'user_id' => $request->user()?->id,
            ]);
        }
    }

    public function fetchOgData(Request $request)
    {
        $request->validate([
            'url' => 'required|url',
        ]);
        // The fragment is not part of a request, and for an encrypted note it is the key: only the bare address is asked.
        $fetchUrl = (string) EncryptedNoteLink::withoutFragment($request->url);
        if (! app(UrlGuard::class)->isSafe($fetchUrl)) {
            return response()->json([
                'success' => false,
                'error' => 'URL is not allowed',
            ], 422);
        }
        try {
            $html = PinnedFetch::page($fetchUrl, 10, 'Mozilla/5.0 (compatible; HEL.ink/1.0; +https://hel.ink)');
            $ogData = [
                'title' => '',
                'description' => '',
                'image' => '',
                'favicon' => '',
                'url' => '',
                'site_name' => '',
            ];
            if (preg_match('/<meta[^>]+property=[\"\\\']og:title[\"\\\'][^>]+content=[\"\\\'](.*?)[\"\\\']/i', $html, $matches)) {
                $ogData['title'] = html_entity_decode($matches[1], ENT_QUOTES);
            } elseif (preg_match('/<title>(.*?)<\/title>/i', $html, $matches)) {
                $ogData['title'] = html_entity_decode($matches[1], ENT_QUOTES);
            }
            if (preg_match('/<meta[^>]+property=[\"\\\']og:description[\"\\\'][^>]+content=[\"\\\'](.*?)[\"\\\']/i', $html, $matches)) {
                $ogData['description'] = html_entity_decode($matches[1], ENT_QUOTES);
            } elseif (preg_match('/<meta[^>]+name=[\"\\\']description[\"\\\'][^>]+content=[\"\\\'](.*?)[\"\\\']/i', $html, $matches)) {
                $ogData['description'] = html_entity_decode($matches[1], ENT_QUOTES);
            }
            if (preg_match('/<meta[^>]+property=[\"\\\']og:image[\"\\\'][^>]+content=[\"\\\'](.*?)[\"\\\']/i', $html, $matches)) {
                $ogData['image'] = RemoteUrl::resolve($request->url, $matches[1]);
            }
            if (preg_match('/<meta[^>]+property=[\"\\\']og:url[\"\\\'][^>]+content=[\"\\\'](.*?)[\"\\\']/i', $html, $matches)) {
                $ogData['url'] = RemoteUrl::resolve($request->url, $matches[1]);
            }
            if (preg_match('/<meta[^>]+property=[\"\\\']og:site_name[\"\\\'][^>]+content=[\"\\\'](.*?)[\"\\\']/i', $html, $matches)) {
                $ogData['site_name'] = html_entity_decode($matches[1], ENT_QUOTES);
            }
            if (preg_match('/<link[^>]+rel=[\"\\\'](?:shortcut icon|icon)[\"\\\'][^>]+href=[\"\\\'](.*?)[\"\\\']/i', $html, $matches)) {
                $ogData['favicon'] = RemoteUrl::resolve($request->url, $matches[1]);
            }

            return response()->json(['success' => true, 'data' => $ogData]);
        } catch (\Exception $e) {
            // The other site failed (404, timeout, TLS...): a problem with that URL, not a server error.
            return response()->json([
                'success' => false,
                'error' => 'Could not fetch Open Graph data',
            ], 422);
        }
    }
}
