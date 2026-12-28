<?php

namespace App\Http\Controllers;

use App\Models\AbuseFlag;
use App\Models\ActivityLog;
use App\Models\Link;
use App\Services\LinkService;
use App\Services\QuotaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * My links, Select mode: move the chosen links to a folder, add a tag, switch them on or off. Only the member's own
 * links are touched, whatever ids are sent; a link switched off by moderation stays off.
 */
class BulkLinkController extends Controller
{
    public function __construct(private readonly LinkService $links, private readonly QuotaService $quotas) {}

    public function __invoke(Request $request): JsonResponse
    {
        $user = $request->user();
        $data = $request->validate([
            'action' => ['required', Rule::in(['move', 'tag', 'activate', 'deactivate'])],
            'ids' => ['required', 'array', 'min:1', 'max:500'],
            'ids.*' => ['integer'],
            'folder_id' => ['nullable', 'required_if:action,move', 'integer', Rule::exists('folders', 'id')->where('user_id', $user->id)],
            'tag_id' => ['required_if:action,tag', 'nullable', 'integer', Rule::exists('tags', 'id')->where('user_id', $user->id)],
        ]);
        $links = Link::where('user_id', $user->id)->whereIn('id', $data['ids'])->get();
        $done = 0;
        $locked = 0;
        $overLimit = 0;
        foreach ($links as $link) {
            switch ($data['action']) {
                case 'move':
                    if ((int) $link->folder_id !== (int) $data['folder_id']) {
                        $link->folder_id = $data['folder_id'];
                        $link->save();
                        $done++;
                    }
                    break;
                case 'tag':
                    $done += count($link->tags()->syncWithoutDetaching([(int) $data['tag_id']])['attached']);
                    break;
                case 'activate':
                    if ($link->status === Link::STATUS_ACTIVE) {
                        break;
                    }
                    if (AbuseFlag::locks('link', $link->id)) {
                        $locked++;
                        break;
                    }
                    // Under the lock of the account, so two requests cannot both take the last place under the cap.
                    $on = $this->quotas->activateWithinLimits($user->id, fn (int $room) => $room > 0 && $link->update(['status' => Link::STATUS_ACTIVE]));
                    $on ? $done++ : $overLimit++;
                    break;
                case 'deactivate':
                    if ($link->status !== Link::STATUS_INACTIVE) {
                        $link->update(['status' => Link::STATUS_INACTIVE]);
                        $done++;
                    }
                    break;
            }
            $this->links->forgetCache($link);
        }
        if ($done > 0) {
            ActivityLog::log('updated', 'Link', null, "Bulk {$data['action']}: {$done} link(s)");
        }

        return response()->json([
            'updated' => $done,
            'locked' => $locked,
            'over_limit' => $overLimit,
            'message' => implode(' ', array_filter([
                $locked > 0 ? trans_choice('{1} 1 link stays off: moderation switched it off.|[2,*] :count links stay off: moderation switched them off.', $locked, ['count' => $locked]) : null,
                $overLimit > 0 ? $this->quotas->activeMessage() : null,
            ])),
        ]);
    }
}
