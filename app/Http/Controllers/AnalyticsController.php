<?php

namespace App\Http\Controllers;

use App\Models\Link;
use App\Models\LinkClick;
use App\Support\ClickInsights;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

class AnalyticsController extends Controller
{
    public function __invoke(Request $request)
    {
        $user = $request->user();
        [$start, $end, $range, $from, $to] = $this->period($request);
        $spanHours = max(1, (int) ceil($start->diffInHours($end ?? now())));
        $countryFilter = $this->textInput($request, 'country', 'all');
        $deviceFilter = $this->textInput($request, 'device', 'all');
        $linkFilter = $this->textInput($request, 'link_id', 'all');
        // The same filters over any period: this one, the one before it, and the last 30 days for the heat map.
        $filtered = function () use ($user, $countryFilter, $deviceFilter, $linkFilter) {
            $query = LinkClick::query()->whereIn('link_id', Link::where('user_id', $user->id)
                ->when($linkFilter !== 'all', fn ($q) => $q->whereKey($linkFilter))->select('id'));
            if ($countryFilter !== 'all') {
                if ($countryFilter === 'unknown') {
                    $query->whereNull('country');
                } else {
                    $query->where('country', $countryFilter);
                }
            }
            if ($deviceFilter !== 'all') {
                $query->where(function ($inner) use ($deviceFilter) {
                    if ($deviceFilter === 'mobile') {
                        $inner->where('user_agent', 'like', '%Mobile%');
                    } else {
                        $inner->where(function ($q) {
                            $q->whereNull('user_agent')->orWhere('user_agent', 'not like', '%Mobile%');
                        });
                    }
                });
            }

            return $query;
        };
        $clicksQuery = $filtered()->where('clicked_at', '>=', $start)->when($end, fn ($q) => $q->where('clicked_at', '<', $end));
        // Only when the clicks of the period before are still all there: they are deleted after self::keptDays() days.
        $before = $start->copy()->subHours($spanHours);
        $previousClicks = $before->lt(now()->subDays(self::keptDays())) ? null
            : $filtered()->where('clicked_at', '>=', $before)->where('clicked_at', '<', $start)->count();
        // Up to three days the chart counts per hour; a longer period counts per day.
        $daily = $spanHours > 72;
        $heatmap = array_fill(0, 7, array_fill(0, 24, 0));
        $filtered()->where('clicked_at', '>=', now()->subDays(30))
            ->selectRaw(sql_date_format('clicked_at', '%w').' as wd, '.sql_date_format('clicked_at', '%H').' as hr, COUNT(*) as total')
            ->groupBy('wd', 'hr')->get()
            ->each(function ($row) use (&$heatmap) {
                $heatmap[((int) $row->wd + 6) % 7][(int) $row->hr] = (int) $row->total; // Monday first
            });
        $counts = $clicksQuery->clone()
            ->selectRaw(sql_date_format('clicked_at', $daily ? '%Y-%m-%d' : '%Y-%m-%d %H:00:00').' as bucket, COUNT(*) as total')
            ->groupBy('bucket')->toBase()->pluck('total', 'bucket');
        // One point for each hour or day of the period, also without clicks. A list, not label => clicks: the same hour
        // comes back on the next day. Beyond one day the label says which.
        $timeline = collect();
        for ($at = $daily ? $start->copy()->startOfDay() : $start->copy()->startOfHour(); $at->lt($end ?? now()); $daily ? $at->addDay() : $at->addHour()) {
            $timeline->push([
                'label' => local_date($at, $daily ? 'MMMd' : ($spanHours > 24 ? 'MMMdHm' : 'Hm')),
                'total' => (int) ($counts[$at->format($daily ? 'Y-m-d' : 'Y-m-d H:00:00')] ?? 0),
            ]);
        }
        // Top links only ranks links that still work; expired/disabled ones are listed separately.
        $byLink = $clicksQuery->clone()->selectRaw('link_id, COUNT(*) as total')->groupBy('link_id')
            ->orderByDesc('total')->orderBy('link_id')->toBase()->pluck('total', 'link_id');
        $live = Link::where('user_id', $user->id)->live()->toBase()->pluck('target_url', 'id');
        $liveTotals = $byLink->intersectByKeys($live);
        $topLinks = $this->ranked($liveTotals);
        $endedLinks = $this->ranked($byLink->intersectByKeys(Link::where('user_id', $user->id)->ended()->toBase()->pluck('id', 'id')));
        $topDestinations = $liveTotals
            ->groupBy(fn ($total, $id) => parse_url((string) $live[$id], PHP_URL_HOST) ?: 'Unknown', true)
            ->map->sum()->sortDesc()->take(10);
        // Every address counts for its domain, however many there are; only the first ten are kept whole.
        $referers = $domains = [];
        foreach ($clicksQuery->clone()->selectRaw("COALESCE(referer, '(direct)') as source_url, COUNT(*) as total")
            ->groupBy('source_url')->orderByDesc('total')->toBase()->cursor() as $row) {
            $url = (string) $row->source_url;
            if (count($referers) < 10) {
                $referers[$url] = (int) $row->total;
            }
            $domain = parse_url($url, PHP_URL_HOST) ?: $url;
            $domains[$domain] = ($domains[$domain] ?? 0) + (int) $row->total;
        }
        arsort($domains);
        $domains = array_slice($domains, 0, 10, true);
        // Countries, regions and cities from one pass: each place is counted once, then added up.
        $places = $clicksQuery->clone()->selectRaw('country, region, city, COUNT(*) as total')->groupBy('country', 'region', 'city')->toBase()->get();
        $sum = fn (string $part) => $places->whereNotNull($part)->groupBy(fn ($row) => $row->country."\0".$row->{$part})
            ->map(fn ($rows) => [$part => $rows[0]->{$part}, 'country' => $rows[0]->country, 'total' => (int) $rows->sum('total')])
            ->sortByDesc('total')->take(10)->values();
        $cities = $sum('city');
        $regions = $sum('region');
        $byCountry = $places->groupBy(fn ($row) => $row->country ?? 'Unknown')->map(fn ($rows) => (int) $rows->sum('total'))->sortDesc();
        $countries = $byCountry->take(10);
        $mapData = $byCountry->forget('Unknown')->mapWithKeys(fn ($total, $code) => [strtoupper($code) => $total])->all();
        $isps = $clicksQuery->clone()->whereNotNull('isp')->selectRaw('isp, COUNT(*) as total')
            ->groupBy('isp')->orderByDesc('total')->limit(10)->toBase()->get();
        // Unique visitors, QR scans against direct clicks, in-app browsers (see ClickInsights).
        $insights = ClickInsights::summarize($clicksQuery);
        $totalClicks = $insights['total'];
        ['browsers' => $browserStats, 'systems' => $osStats] = ClickInsights::agents($clicksQuery, $totalClicks);
        $countryCount = $insights['countries'];
        $devices = collect(['Mobile' => $insights['mobile'], 'Desktop' => $totalClicks - $insights['mobile']])->filter();
        $availableCountries = LinkClick::query()->whereIn('link_id', Link::where('user_id', $user->id)->select('id'))
            ->distinct()->toBase()->get(['country']);
        $availableDevices = collect(['Desktop', 'Mobile']);
        // Visitor IPs, cities and networks are never listed per visit; owners
        // only see aggregates, so a link cannot be used to locate someone.
        $recentIps = $clicksQuery
            ->clone()
            ->latest('clicked_at')
            ->limit(20)
            ->get(['country', 'clicked_at']);
        // The picker searches through analytics.links, so the page only needs the one link that is already chosen.
        $selectedLink = $linkFilter !== 'all' && ctype_digit($linkFilter)
            ? Link::where('user_id', $user->id)->whereKey((int) $linkFilter)->first(['id', 'slug'])
            : null;

        $keptDays = self::keptDays();

        return view('analytics', compact(
            'keptDays',
            'topLinks',
            'endedLinks',
            'referers',
            'domains',
            'countries',
            'cities',
            'regions',
            'isps',
            'devices',
            'browserStats',
            'osStats',
            'mapData',
            'range',
            'from',
            'to',
            'availableCountries',
            'availableDevices',
            'countryFilter',
            'deviceFilter',
            'topDestinations',
            'timeline',
            'totalClicks',
            'countryCount',
            'selectedLink',
            'linkFilter',
            'recentIps',
            'previousClicks',
            'heatmap',
            'insights'
        ));
    }

    /**
     * The five links with the most clicks, with the links themselves.
     *
     * @param  Collection<int, int>  $totals  link id => clicks, most first
     */
    private function ranked(Collection $totals): Collection
    {
        $totals = $totals->take(5);
        $links = Link::findMany($totals->keys())->keyBy('id');

        return $totals->map(fn ($total, $id) => (object) ['link' => $links->get($id), 'total' => (int) $total])->values();
    }

    /** The preset periods, in hours. */
    public const RANGES = ['24h' => 24, '7d' => 168, '30d' => 720];

    /** How long a click stays in the log (clicks:purge). Nothing older can be shown, so no period reaches further back. */
    public static function keptDays(): int
    {
        return (int) config('shortener.analytics_days', 30);
    }

    /**
     * The period to show: a preset (?range=7d, the default), a custom range of whole days (?range=custom&from=&to=,
     * no further back than the log, never in the future), or an old ?hours= link (kept so bookmarks still work).
     *
     * @return array{0: Carbon, 1: ?Carbon, 2: string, 3: string, 4: string} start, end (null: up to now), range key, from, to (Y-m-d)
     */
    private function period(Request $request): array
    {
        $key = $this->textInput($request, 'range');
        $now = now();
        if ($key === 'custom') {
            $from = $this->dateInput($request, 'from');
            $to = $this->dateInput($request, 'to');
            if ($from && $to) {
                if ($from->gt($to)) {
                    [$from, $to] = [$to, $from];
                }
                $today = $now->copy()->startOfDay();
                $oldest = $today->copy()->subDays(self::keptDays());
                $to = $to->min($today)->max($oldest);
                $from = $from->max($oldest)->min($to);
                $end = $to->copy()->addDay();

                return [$from, $end->gte($now) ? null : $end, 'custom', $from->toDateString(), $to->toDateString()];
            }
            $key = '7d';
        }
        if ($key === '90d') {
            $key = '30d'; // offered until 2.7, for clicks that were already deleted
        }
        if (! isset(self::RANGES[$key]) && $request->has('hours')) {
            $hours = min(max($request->integer('hours', 168), 1), self::keptDays() * 24);
            $key = (string) array_search($hours, self::RANGES, true) ?: $hours.'h';
        } else {
            $hours = self::RANGES[$key] ?? self::RANGES['7d'];
            $key = isset(self::RANGES[$key]) ? $key : '7d';
        }
        $start = $now->copy()->subHours($hours);

        return [$start, null, $key, $start->toDateString(), $now->toDateString()];
    }

    private function dateInput(Request $request, string $name): ?Carbon
    {
        $value = $this->textInput($request, $name);
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }
        try {
            return Carbon::createFromFormat('!Y-m-d', $value);
        } catch (\Throwable) {
            return null;
        }
    }
}
