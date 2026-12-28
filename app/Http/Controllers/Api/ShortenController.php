<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Controllers\HandlesSlugs;
use App\Models\ActivityLog;
use App\Models\Folder;
use App\Models\Link;
use App\Models\RetiredSlug;
use App\Services\LinkService;
use App\Services\QuotaService;
use App\Support\DeepLinks;
use App\Support\DestinationCheck;
use App\Support\EncryptedNoteLink;
use App\Support\LinkLimits;
use App\Support\LinkModeration;
use App\Support\LinkRouting;
use Hop\Safety\LinkSafety;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * The token API (link.hel.ink/api): create, read and delete a short link.
 * `hop.token:{scope}` (hop/auth) has already resolved the token's owner as
 * the request user. Request and response shapes are documented in README, "API".
 */
class ShortenController extends Controller
{
    use HandlesSlugs;

    public function __construct(
        private LinkService $links
    ) {}

    /**
     * GET /api/me/links: the caller's links that still resolve, newest first, for a picker in another HOP app.
     * ?search= matches the title, the destination or the slug; ?limit= 1..50 (default 20); ?cursor= is the
     * `next` of the previous page. Only the caller's own links: the token's owner is the request user.
     */
    public function index(Request $request): JsonResponse
    {
        $search = is_string($request->query('search')) ? trim(mb_substr($request->query('search'), 0, 100)) : '';
        $limit = max(1, min(50, (int) ($request->query('limit') ?: 20)));
        $cursor = max(0, (int) $request->query('cursor'));
        $like = '%'.addcslashes($search, '%_\\').'%';
        $rows = Link::query()->live()
            ->where('links.user_id', $request->user()->id)
            ->when($cursor > 0, fn ($q) => $q->where('links.id', '<', $cursor))
            ->when($search !== '', fn ($q) => $q->where(fn ($sub) => $sub
                ->where('links.custom_title', 'like', $like)
                ->orWhere('links.target_url', 'like', $like)
                ->orWhere('links.slug', 'like', $like)))
            ->orderByDesc('links.id')
            ->limit($limit + 1)
            ->get();
        $more = $rows->count() > $limit;
        $rows = $rows->take($limit);

        return response()->json([
            'data' => $rows->map(fn (Link $link) => [
                'id' => $link->id,
                'slug' => $link->slug,
                'title' => (string) ($link->custom_title ?: $link->slug),
                'url' => $link->target_url,
                'short_url' => $link->short_url,
                'created_at' => $link->created_at?->toIso8601String(),
            ])->values(),
            'next' => $more ? (string) $rows->last()->id : '',
        ])->header('Cache-Control', 'no-store');
    }

    /** GET /api/links/{slug}: one of the caller's links with every click it ever had (not only the ones still in the log). */
    public function show(Request $request, string $slug): JsonResponse
    {
        $link = $this->ownLink($request, $slug);

        return response()->json(['success' => true, 'data' => $this->payload($link) + ['clicks' => (int) $link->clicks]]);
    }

    /**
     * DELETE /api/links/{slug}: remove one of the caller's links (and its QR code). The hub offers `link:write`
     * ("Edit and delete short links") and no `link:delete`, so the route accepts either; `link:*` and a token without
     * scopes cover both.
     */
    public function destroy(Request $request, string $slug): JsonResponse
    {
        $link = $this->ownLink($request, $slug);
        if ($link->qr_code_path) {
            Storage::disk('public')->delete($link->qr_code_path);
        }
        $link->tags()->detach();
        $link->comments()->delete();
        $moderated = LinkModeration::stands($link);
        $link->delete();
        // Held for its owner; the name of a link under moderation stays closed to them too, or it would be a way around the decision.
        if (! $moderated) {
            RetiredSlug::hold($link->slug, (int) $link->user_id);
        }
        $this->links->forgetCache($link);
        ActivityLog::log('deleted', 'Link', $link->id, "Deleted link via API: {$link->slug}");

        return response()->json(['success' => true, 'message' => 'Link deleted']);
    }

    /**
     * 422: `messages` lists what is wrong per field, `message` is the first of them in one line, for clients that show
     * a single text (BioHop, ShareX).
     *
     * @param  array<string, list<string>>  $messages
     */
    private function invalid(array $messages): JsonResponse
    {
        return response()->json([
            'success' => false,
            'error' => 'Validation Error',
            'message' => (string) collect($messages)->flatten()->first(),
            'messages' => $messages,
        ], 422);
    }

    private function ownLink(Request $request, string $slug): Link
    {
        $link = Link::where('slug', $slug)->where('user_id', $request->user()->id)->first();
        if (! $link) {
            abort(response()->json(['success' => false, 'error' => 'Not Found', 'message' => 'No such link on this account'], 404));
        }

        return $link;
    }

    /** @return array<string, mixed> */
    private function payload(Link $link): array
    {
        return [
            'url' => $link->short_url,
            'slug' => $link->slug,
            'target_url' => $link->target_url,
            'title' => $link->custom_title,
            'status' => $link->status,
            'content_warning' => $link->content_warning ?? 'none',
            'warning_reason' => $link->warning_reason,
            'created_at' => $link->created_at->toIso8601String(),
            'expires_at' => $link->expires_at?->toIso8601String(),
            'starts_at' => $link->starts_at?->toIso8601String(),
            'max_clicks' => $link->max_clicks,
            'fallback_url' => $link->fallback_url,
            'routing_rules' => $link->routing_rules ?? [],
            'ab_variants' => $link->ab_variants ?? [],
            'app_links' => $link->app_links,
            'redirect_type' => (string) ($link->redirect_type ?? '302'),
        ];
    }

    /**
     * POST /api/shorten: create a short link (scope link:create). BioHop calls this for its blocks.
     *
     * @return JsonResponse
     */
    public function store(Request $request)
    {
        // Validate the request
        $request->merge(LinkRouting::tidy($request->all()));
        $request->merge(DeepLinks::tidy($request->all()));
        if (is_string($request->input('url'))) {
            // Add https:// if missing, before the rule below asks for a complete address.
            $request->merge(['url' => LinkRouting::address($request->input('url'))]);
        }
        if (is_string($request->input('fallback_url'))) {
            $request->merge(['fallback_url' => LinkRouting::written($request->input('fallback_url'))]);
        }
        $minSlugLength = config('shortener.min_custom_slug_length', 3);
        $validator = Validator::make($request->all(), [
            'url' => 'required|url|max:2048',
            // The alias rule is the link form's (ManageLinkRequest): letters, numbers and hyphens, 3 to 48.
            'alias' => "nullable|string|min:{$minSlugLength}|max:48|regex:/^[a-z0-9-]+$/i",
            'folder' => 'nullable|string|max:255',
            // Stored as custom_title, with the limit of the link form (ManageLinkRequest). BioHop sends the title of its block.
            'title' => 'nullable|string|max:255',
            'content_warning' => 'nullable|string|in:none,sensitive,adult',
            'warning_reason' => 'nullable|string|max:255',
            'expires_at' => 'nullable|date|after:now',
            // The link password rule is the link form's (ManageLinkRequest): at least 6 letters.
            'password' => 'nullable|string|min:6|max:50',
            'redirect_type' => 'nullable|in:301,302,307,308',
            ...LinkLimits::rules(),
            ...LinkRouting::rules(),
            ...DeepLinks::rules(),
        ]);
        $validator->after(function ($v) use ($request) {
            if (! $v->errors()->has('fallback_url') && $problem = LinkLimits::fallbackProblem($request->input('fallback_url'))) {
                $v->errors()->add('fallback_url', $problem);
            }
            foreach (['starts_at', 'expires_at'] as $field) {
                if (! $v->errors()->has($field) && $problem = LinkLimits::dateProblem($request->input($field))) {
                    $v->errors()->add($field, $problem);
                }
            }
            if ($problem = LinkLimits::orderProblem($request->input('starts_at'), $request->input('expires_at'))) {
                $v->errors()->add('expires_at', $problem);
            }
            LinkRouting::check($v, $request->all());
            DeepLinks::check($v, $request->all());
            app(EncryptedNoteLink::class)->refuseIn($v, $request->all(), ['warning_reason', 'folder', 'title']);
            if (! $v->errors()->any()) {
                DestinationCheck::refuse($v, $request->except('wa_mode', 'wa_numbers', 'target_url'));
            }
        });
        if ($validator->fails()) {
            return $this->invalid($validator->errors()->toArray());
        }
        $user = $request->user();
        if (! $user->hasVerifiedEmail()) {
            return response()->json([
                'success' => false,
                'error' => 'Email Not Verified',
                'message' => 'Verify your email address before creating links.',
            ], 403);
        }
        $targetUrl = $request->input('url');
        // A destination on this site's own /l/ path would send visitors in a circle.
        if (LinkLimits::pointsAtShortLinks($targetUrl)) {
            return $this->invalid(['url' => [__('This is already a short link. Paste the final page address instead.')]]);
        }
        if ($problem = LinkLimits::hostProblem($targetUrl)) {
            return $this->invalid(['url' => [__($problem)]]);
        }
        if ($reason = app(LinkSafety::class)->rejectionReason($targetUrl, trim($this->textInput($request, 'alias').' '.$this->textInput($request, 'title')))) {
            return $this->invalid(['url' => [$reason]]);
        }
        // Check user quota
        if (! app(QuotaService::class)->checkUserLimits($user->id)) {
            return response()->json([
                'success' => false,
                'error' => 'Quota Exceeded',
                'message' => 'Daily link quota reached. Please try again tomorrow.',
            ], 429);
        }
        try {
            // Prepare folder
            $folderId = null;
            if ($request->filled('folder')) {
                // Created if there is none with this name, while the account has room for one
                $quotas = app(QuotaService::class);
                $name = $request->input('folder');
                $folder = Folder::named($user->id, $name) ?? $quotas->addWithinCap($user->id, 'folders', fn () => Folder::namedOrNew($user->id, $name));
                if (! $folder) {
                    throw ValidationException::withMessages(['folder' => $quotas->collectionMessage('folders')]);
                }
                $folderId = $folder->id;
            } else {
                // Use default folder
                $defaultFolder = Folder::where('user_id', $user->id)
                    ->where('is_default', true)
                    ->first();
                if ($defaultFolder) {
                    $folderId = $defaultFolder->id;
                }
            }
            // Prepare slug (alias)
            $slug = $this->prepareSlug($request->input('alias'), null, $user->id);
            // Create the link
            $link = app(QuotaService::class)->createWithinLimits($user->id, fn () => $user->links()->create([
                'target_url' => $targetUrl,
                'slug' => $slug,
                'status' => Link::STATUS_ACTIVE,
                'content_warning' => $request->input('content_warning', 'none') ?: 'none',
                'warning_reason' => $request->input('warning_reason'),
                'folder_id' => $folderId,
                'custom_title' => $request->input('title'),
                'redirect_type' => $request->input('redirect_type', '302') ?: '302',
                'expires_at' => $request->input('expires_at'),
                'max_clicks' => $request->filled('max_clicks') ? (int) $request->input('max_clicks') : null,
                'starts_at' => $request->input('starts_at') ?: null,
                'fallback_url' => $request->input('fallback_url') ?: null,
                ...LinkRouting::columns($request->all()),
                ...DeepLinks::columns($request->all()),
                'password_hash' => $request->filled('password')
                    ? Hash::make($request->input('password'))
                    : null,
            ]));
            if (! $link) {
                return response()->json([
                    'success' => false,
                    'error' => 'Quota Exceeded',
                    'message' => 'Daily link quota reached. Please try again tomorrow.',
                ], 429);
            }
            // Generate QR code
            $this->links->generateQr($link);
            $this->links->forgetCache($link);
            // Log activity
            ActivityLog::log(
                'created',
                'Link',
                $link->id,
                "Created link via API: {$link->slug} → ".EncryptedNoteLink::withoutFragment($link->target_url)
            );

            // Return success response
            return response()->json([
                'success' => true,
                'data' => $this->payload($link),
                'message' => 'Link created successfully',
            ], 201);
        } catch (ValidationException $e) {
            // the shared name check calls the field "slug"; a caller of the API sent "alias"
            $messages = $e->errors();
            if (isset($messages['slug'])) {
                $messages = ['alias' => $messages['slug']] + $messages;
                unset($messages['slug']);
            }

            return $this->invalid($messages);
        } catch (\Exception $e) {
            \Log::error('API link creation failed', [
                'error' => $e->getMessage(),
                'user_id' => $user->id,
            ]);

            return response()->json([
                'success' => false,
                'error' => 'Server Error',
                'message' => 'An error occurred while creating the link',
            ], 500);
        }
    }
}
