<?php

namespace App\Http\Controllers;

use App\Models\LinkClick;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * LinkHop's own settings: export of links (CSV) and the activity log. Profile,
 * password, 2FA, API tokens and account deletion are the hub's pages.
 */
class SettingsController extends Controller
{
    public const ACTIVITY_PER_PAGE = 25;

    public const ACTIVITY_TYPES = ['created', 'updated', 'deleted'];

    public function index(Request $request)
    {
        $user = $request->user();
        $activityQuery = DB::table('activity_logs')
            ->where('user_id', $user->id)
            ->orderBy('created_at', 'desc');
        $activityFrom = $this->textInput($request, 'activity_from');
        $activityTo = $this->textInput($request, 'activity_to');
        if ($activityFrom !== '') {
            $activityQuery->whereDate('created_at', '>=', $activityFrom);
        }
        if ($activityTo !== '') {
            $activityQuery->whereDate('created_at', '<=', $activityTo);
        }
        // The kinds of entry the log holds. Sign-ins are recorded at the hub, not here, so there is no such filter.
        $activityType = $this->textInput($request, 'activity_type');
        if (in_array($activityType, self::ACTIVITY_TYPES, true)) {
            $activityQuery->where('action', $activityType);
        } else {
            $activityType = '';
        }
        // 25 a page with Back and Next; the filters ride along in the page links.
        $activityLogs = $activityQuery->simplePaginate(self::ACTIVITY_PER_PAGE, ['*'], 'activity_page')
            ->withQueryString()->fragment('activity');
        $folders = $user->folders()->orderBy('name')->get();
        $tags = $user->tags()->orderBy('name')->get();

        return view('settings', [
            'activityLogs' => $activityLogs,
            'activityFrom' => $activityFrom,
            'activityTo' => $activityTo,
            'activityType' => $activityType,
            'folders' => $folders,
            'tags' => $tags,
            'webhooks' => $user->webhookEndpoints()->with(['deliveries' => fn ($q) => $q->latest('id')->limit(10)])->orderBy('id')->get(),
        ]);
    }

    /** The opt-out of the destination monitor (and its email) for all of this person's links. */
    public function updateMonitoring(Request $request)
    {
        $request->user()->forceFill(['monitor_destinations' => $request->boolean('monitor_destinations')])->save();

        return redirect()->route('settings')->with('active_tab', 'notifications')->with('status', __('Saved.'));
    }

    public function exportData(Request $request)
    {
        $user = $request->user();
        $query = $user->links()->with(['folder', 'tags']);
        if ($request->filled('date_from')) {
            $query->whereDate('created_at', '>=', $request->date_from);
        }
        if ($request->filled('date_to')) {
            $query->whereDate('created_at', '<=', $request->date_to);
        }
        if ($request->filled('folder_id')) {
            if ($request->folder_id === 'default') {
                $query->whereNull('folder_id');
            } else {
                $query->where('folder_id', $request->folder_id);
            }
        }
        if ($request->filled('tag_id')) {
            $query->whereHas('tags', function ($q) use ($request) {
                $q->where('tags.id', $request->tag_id);
            });
        }
        if (is_numeric($request->input('min_clicks'))) {
            $query->where('clicks', '>=', $request->input('min_clicks'));
        }
        $sortBy = $request->input('sort_by', 'created_at');
        if ($sortBy === 'most_clicked') {
            $query->orderByDesc('clicks');
        } elseif ($sortBy === 'least_clicked') {
            $query->orderBy('clicks');
        } elseif ($sortBy === 'newest') {
            $query->orderByDesc('created_at');
        } elseif ($sortBy === 'oldest') {
            $query->orderBy('created_at');
        } else {
            $query->orderByDesc('created_at');
        }
        $links = $query->get();
        $filename = 'helink-export-'.now()->format('Y-m-d-His').'.csv';
        $headers = [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => "attachment; filename=\"$filename\"",
        ];
        // Total and last click are kept with the link. Visitors are counted from the click log, which clicks:purge empties.
        $days = (int) config('shortener.analytics_days');
        $callback = function () use ($links, $days) {
            $file = fopen('php://output', 'w');
            fputcsv($file, [
                'Short Link',
                'Destination URL',
                'Redirect Type',
                'Folder',
                'Tags',
                'Password Protected',
                'Status',
                'Total Clicks',
                "Unique Visitors (Last {$days} Days)",
                'Created At',
                'Expires At',
                'Last Clicked',
            ]);
            // Five hundred links at a time: one question to the database for all their visitors, not one per link.
            foreach ($links->chunk(500) as $some) {
                // Per day, like the link's own page: the hash of a visitor changes every day.
                $visitors = LinkClick::whereIn('link_id', $some->modelKeys())->groupBy('link_id')
                    ->selectRaw('link_id, count(distinct visitor_hash) as visitors')->pluck('visitors', 'link_id');
                foreach ($some as $link) {
                    fputcsv($file, csv_safe([
                        $link->short_url,
                        $link->target_url,
                        $link->redirect_type ?? '302',
                        $link->folder->name ?? 'Default',
                        $link->tags->pluck('name')->join(', '),
                        $link->requiresPassword() ? 'Yes' : 'No',
                        ucfirst($link->status),
                        (int) $link->clicks,
                        (int) ($visitors[$link->id] ?? 0),
                        $link->created_at->format('Y-m-d H:i:s'),
                        $link->expires_at ? $link->expires_at->format('Y-m-d H:i:s') : 'Never',
                        $link->last_clicked_at?->format('Y-m-d H:i:s') ?? 'Never',
                    ]));
                }
            }
            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }

    public function exportAnalytics(Request $request)
    {
        return $this->exportData($request);
    }
}
