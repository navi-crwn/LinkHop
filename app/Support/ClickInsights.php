<?php

namespace App\Support;

use App\Services\UserAgentService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;

/**
 * What a set of clicks says beyond how many there are: distinct visitors, QR scans against direct clicks, the apps
 * whose built-in browsers opened the link, and the browsers and systems. Takes a LinkClick query already limited to the
 * links and period. Everything that is one number comes from one pass over the clicks.
 */
class ClickInsights
{
    /** So many different user agents are told apart. Real visitors stay far below it; a script that makes them up does not; its clicks count as "Other". */
    private const MAX_AGENTS = 1000;

    /**
     * @return array{
     *     total: int,
     *     mobile: int,
     *     proxy: int,
     *     countries: int,
     *     unique: int,
     *     sources: array{direct: int, qr: int, other: int},
     *     in_app: array<string, int>,
     *     in_app_total: int
     * }
     */
    public static function summarize(Builder $clicks): array
    {
        $row = (clone $clicks)->toBase()->selectRaw(implode(', ', [
            'COUNT(*) as total',
            "SUM(CASE WHEN user_agent LIKE '%Mobile%' THEN 1 ELSE 0 END) as mobile",
            'SUM(CASE WHEN is_proxy = 1 THEN 1 ELSE 0 END) as proxy',
            "COUNT(DISTINCT COALESCE(country, 'Unknown')) as countries",
            // Distinct per day: someone who comes back tomorrow is counted again (the hash rotates, see VisitorHash::daily).
            'COUNT(DISTINCT visitor_hash) as visitors',
            'SUM(CASE WHEN source = ? THEN 1 ELSE 0 END) as direct',
            'SUM(CASE WHEN source = ? THEN 1 ELSE 0 END) as qr',
            'COUNT(source) as sources',
            'COUNT(in_app) as in_app',
        ]), [ClickSource::DIRECT, ClickSource::QR])->first();
        $n = array_map(intval(...), (array) $row);

        return [
            'total' => $n['total'],
            'mobile' => $n['mobile'],
            'proxy' => $n['proxy'],
            'countries' => $n['countries'],
            'unique' => $n['visitors'],
            'sources' => ['direct' => $n['direct'], 'qr' => $n['qr'], 'other' => $n['sources'] - $n['direct'] - $n['qr']],
            'in_app' => $n['in_app'] === 0 ? [] : (clone $clicks)->whereNotNull('in_app')
                ->selectRaw('in_app, COUNT(*) as total')->groupBy('in_app')->orderByDesc('total')->limit(12)
                ->pluck('total', 'in_app')->map(fn ($n) => (int) $n)->all(),
            'in_app_total' => $n['in_app'],
        ];
    }

    /**
     * The ten most used browsers and systems, and "Other" for the rest, so each list adds up to all the clicks. The database
     * counts each user agent, so every one is read only once, and what it says is remembered for a week.
     *
     * @param  int  $total  all the clicks (summarize)
     * @return array{browsers: array<string, int>, systems: array<string, int>}
     */
    public static function agents(Builder $clicks, int $total): array
    {
        $counts = (clone $clicks)->selectRaw("COALESCE(user_agent, '') as agent, COUNT(*) as total")
            ->groupBy('agent')->orderByDesc('total')->limit(self::MAX_AGENTS)->toBase()->pluck('total', 'agent');
        $keys = $counts->keys()->mapWithKeys(fn ($agent) => [(string) $agent => 'user-agent:'.sha1((string) $agent)]);
        $known = $keys->isEmpty() ? [] : Cache::many($keys->values()->all());
        $new = $browsers = $systems = [];
        foreach ($counts as $agent => $count) {
            $says = $known[$keys[$agent]] ?? null;
            if ($says === null) {
                $parsed = app(UserAgentService::class)->parse((string) $agent);
                $new[$keys[$agent]] = $says = [$parsed['browser'], $parsed['os']];
            }
            foreach ([[&$browsers, $says[0]], [&$systems, $says[1]]] as [&$list, $name]) {
                $list[$name ?: 'Unknown'] = ($list[$name ?: 'Unknown'] ?? 0) + (int) $count;
            }
            unset($list);
        }
        if ($new !== []) {
            Cache::putMany($new, 604800);
        }

        return ['browsers' => self::top($browsers, $total), 'systems' => self::top($systems, $total)];
    }

    /**
     * @param  array<string, int>  $list
     * @return array<string, int>
     */
    private static function top(array $list, int $total): array
    {
        arsort($list);
        $top = array_slice($list, 0, 10, true);
        $other = $total - array_sum($top);

        return $other > 0 ? $top + ['Other' => $other] : $top;
    }
}
