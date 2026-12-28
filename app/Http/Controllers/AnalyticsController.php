<?php

namespace App\Http\Controllers;

use App\Models\Link;
use App\Models\LinkClick;
use App\Services\UserAgentService;
use App\Support\ClickInsights;
use Carbon\Carbon;
use Illuminate\Http\Request;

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
            $query = LinkClick::query()->whereHas('link', fn ($q) => $q->where('user_id', $user->id));
            if ($linkFilter !== 'all') {
                $query->where('link_id', $linkFilter);
            }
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
        $timeline = $clicksQuery
            ->clone()
            ->selectRaw(sql_date_format('clicked_at', $daily ? '%Y-%m-%d' : '%Y-%m-%d %H:00:00').' as bucket, COUNT(*) as total')
            ->groupBy('bucket')
            ->orderBy('bucket')
            ->get()
            ->mapWithKeys(fn ($row) => [
                Carbon::parse($row->bucket)->translatedFormat($daily ? 'j M' : 'H:i') => (int) $row->total,
            ]);
        // Top links only ranks links that still work; expired/disabled ones are listed separately.
        $topLinks = $clicksQuery
            ->clone()
            ->whereHas('link', fn ($q) => $q->live())
            ->selectRaw('link_id, COUNT(*) as total')
            ->groupBy('link_id')
            ->orderByDesc('total')
            ->limit(5)
            ->with('link')
            ->get();
        $endedLinks = $clicksQuery
            ->clone()
            ->whereHas('link', fn ($q) => $q->ended())
            ->selectRaw('link_id, COUNT(*) as total')
            ->groupBy('link_id')
            ->orderByDesc('total')
            ->limit(5)
            ->with('link')
            ->get();
        $topDestinations = $topLinks->groupBy(function ($item) {
            $url = $item->link->target_url ?? '';
            $host = parse_url($url, PHP_URL_HOST);

            return $host ?: 'Unknown';
        })->map(function ($group) {
            return $group->sum('total');
        })->sortDesc();
        $referers = $clicksQuery
            ->clone()
            ->selectRaw('COALESCE(referer, "(direct)") as referer, COUNT(*) as total')
            ->groupBy('referer')
            ->orderByDesc('total')
            ->limit(5)
            ->pluck('total', 'referer');
        $countries = $clicksQuery
            ->clone()
            ->selectRaw('COALESCE(country, "Unknown") as country, COUNT(*) as total')
            ->groupBy('country')
            ->orderByDesc('total')
            ->limit(5)
            ->pluck('total', 'country');
        $cities = $clicksQuery
            ->clone()
            ->whereNotNull('city')
            ->selectRaw('city, country, COUNT(*) as total')
            ->groupBy('city', 'country')
            ->orderByDesc('total')
            ->limit(10)
            ->get()
            ->map(fn ($item) => [
                'city' => $item->city,
                'country' => $item->country,
                'total' => $item->total,
            ]);
        $regions = $clicksQuery
            ->clone()
            ->whereNotNull('region')
            ->selectRaw('region, country, COUNT(*) as total')
            ->groupBy('region', 'country')
            ->orderByDesc('total')
            ->limit(10)
            ->get()
            ->map(fn ($item) => [
                'region' => $item->region,
                'country' => $item->country,
                'total' => $item->total,
            ]);
        $isps = $clicksQuery
            ->clone()
            ->whereNotNull('isp')
            ->selectRaw('isp, COUNT(*) as total')
            ->groupBy('isp')
            ->orderByDesc('total')
            ->limit(10)
            ->get()
            ->map(fn ($item) => [
                'isp' => $item->isp,
                'total' => $item->total,
            ]);
        $devices = $clicksQuery
            ->clone()
            ->selectRaw('CASE WHEN user_agent LIKE "%Mobile%" THEN "Mobile" ELSE "Desktop" END as device, COUNT(*) as total')
            ->groupBy('device')
            ->pluck('total', 'device');
        $userAgentService = app(UserAgentService::class);
        $clicksForAgents = $clicksQuery->clone()->whereNotNull('user_agent')->take(1000)->get();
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
        $browserStats = array_slice($browserStats, 0, 8, true);
        $osStats = array_slice($osStats, 0, 8, true);
        $proxyStats = [
            'total' => $clicksQuery->clone()->where('is_proxy', true)->count(),
            'percentage' => 0,
            'by_type' => $clicksQuery
                ->clone()
                ->where('is_proxy', true)
                ->whereNotNull('proxy_type')
                ->selectRaw('proxy_type, COUNT(*) as total')
                ->groupBy('proxy_type')
                ->pluck('total', 'proxy_type')
                ->toArray(),
        ];
        $totalClicks = $clicksQuery->clone()->count();
        if ($totalClicks > 0) {
            $proxyStats['percentage'] = round(($proxyStats['total'] / $totalClicks) * 100, 1);
        }
        $mapData = $clicksQuery
            ->clone()
            ->whereNotNull('country')
            ->selectRaw('country, COUNT(*) as total')
            ->groupBy('country')
            ->get()
            ->pluck('total', 'country')
            ->mapWithKeys(fn ($count, $code) => [strtoupper($code) => $count])
            ->toArray();
        // Unique visitors, QR scans against direct clicks, in-app browsers (see ClickInsights).
        $insights = ClickInsights::summarize($clicksQuery->clone());
        $countryCount = $clicksQuery
            ->clone()
            ->selectRaw('COUNT(DISTINCT COALESCE(country, "Unknown")) as total')
            ->value('total') ?? 0;
        $availableCountries = LinkClick::query()
            ->whereHas('link', fn ($q) => $q->where('user_id', $user->id))
            ->selectRaw('COALESCE(country, "Unknown") as label, country')
            ->groupBy('country', 'label')
            ->orderBy('label')
            ->get();
        $availableDevices = collect(['Desktop', 'Mobile']);
        // Visitor IPs, cities and networks are never listed per visit; owners
        // only see aggregates, so a link cannot be used to locate someone.
        $recentIps = $clicksQuery
            ->clone()
            ->latest()
            ->limit(20)
            ->get(['country', 'created_at']);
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
            'countries',
            'cities',
            'regions',
            'isps',
            'proxyStats',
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
