<?php

namespace App\Http\Controllers\Internal;

use App\Http\Controllers\Controller;
use App\Models\LinkClick;
use App\Models\QrCode;
use App\Models\User;
use App\Services\UserDeletion;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * What LinkHop holds for one account, for the hub (signed requests, see
 * VerifyHubRequest). The hub owns the account itself; this app only owns the
 * links, folders, tags and comments under it.
 */
class AccountDataController extends Controller
{
    /**
     * GET /internal/accounts/{user}/export: everything the member put into LinkHop, as JSON (the hub bundles every
     * app's answer). Secrets stay out: the link password (only whether there is one) and the webhook secret.
     */
    public function export(User $user): JsonResponse
    {
        $links = $user->links()->with(['folder:id,name', 'tags:id,name', 'comments'])->get()->map(fn ($l) => [
            'slug' => $l->slug,
            'short_url' => $l->short_url,
            'target_url' => $l->target_url,
            'status' => $l->status,
            'redirect_type' => $l->redirect_type,
            'folder' => $l->folder?->name,
            'tags' => $l->tags->pluck('name')->values(),
            'password_protected' => $l->requiresPassword(),
            'clicks' => (int) $l->clicks,
            'last_clicked_at' => $l->last_clicked_at?->toIso8601String(),
            'created_at' => $l->created_at?->toIso8601String(),
            'starts_at' => $l->starts_at?->toIso8601String(),
            'expires_at' => $l->expires_at?->toIso8601String(),
            'max_clicks' => $l->max_clicks,
            'fallback_url' => $l->fallback_url,
            'routing_rules' => $l->routing_rules ?? [],
            'ab_variants' => $l->ab_variants ?? [],
            'app_links' => $l->app_links,
            'whatsapp' => $l->wa_mode === null ? null : ['mode' => $l->wa_mode, 'numbers' => collect($l->wa_numbers)
                ->map(fn ($n) => ['number' => $n['number'] ?? null, 'weight' => $n['weight'] ?? 1, 'message' => $n['message'] ?? ''])->values()],
            'content_warning' => $l->content_warning ?? 'none',
            'warning_reason' => $l->warning_reason,
            'social_preview' => ['title' => $l->custom_title, 'description' => $l->custom_description, 'image' => $l->custom_image_url],
            'qr' => ['colour' => $l->qr_fg_color, 'background' => $l->qr_bg_color, 'logo' => $l->qr_logo_url],
            'comments' => $l->comments->map(fn ($c) => [
                'text' => $c->body, 'by_you' => (int) $c->user_id === (int) $user->id, 'created_at' => $c->created_at?->toIso8601String(),
            ])->values(),
        ]);

        $codes = QrCode::where('user_id', $user->id)->orderBy('created_at')->get()
            ->map(fn (QrCode $q) => ['type' => $q->type, 'created_at' => $q->created_at?->toIso8601String(), 'open' => $q->opened()]);

        return response()->json(['ok' => true, 'app' => 'linkhop', 'data' => [
            'links' => $links,
            'folders' => $user->folders()->orderBy('name')->get(['name', 'is_default', 'created_at']),
            'tags' => $user->tags()->orderBy('name')->get(['name', 'created_at']),
            'webhooks' => $user->webhookEndpoints()->orderBy('id')->get()->map(fn ($w) => [
                'url' => $w->url, 'events' => $w->events, 'active' => $w->is_active, 'created_at' => $w->created_at?->toIso8601String(),
            ])->values(),
            // the member's own saved codes, with what they carry (the hub bundles this into the member's own download)
            'qr_codes' => $codes->filter(fn (array $c) => $c['open'] !== null)->map(fn (array $c) => [
                'type' => $c['type'], 'label' => $c['open']['label'], 'content' => $c['open']['payload'], 'created_at' => $c['created_at'],
            ])->values(),
            // saved codes that could not be opened (the app key changed): counted, not exported
            'qr_codes_unreadable' => $codes->filter(fn (array $c) => $c['open'] === null)->count(),
        ]]);
    }

    /** GET /internal/accounts/{user}/summary: a few counts for the hub dashboard card (numbers only, no content). */
    public function summary(User $user): JsonResponse
    {
        return response()->json(['ok' => true, 'app' => 'linkhop', 'data' => [
            'links' => $user->links()->count(),
            'clicks_7d' => LinkClick::whereIn('link_id', $user->links()->select('id'))->where('clicked_at', '>=', now()->subDays(7))->count(),
        ]]);
    }

    /** DELETE /internal/accounts/{user}: remove this app's rows and files for the account (the hub deletes the user). */
    public function purge(int $user, Request $request, UserDeletion $deletion): JsonResponse
    {
        $stats = $deletion->purgeById(
            $user,
            (array) $request->input('qr_codes', []),
            (array) $request->input('bio_uploads', []),
        );

        return response()->json(['ok' => true, 'app' => 'linkhop', 'data' => $stats]);
    }
}
