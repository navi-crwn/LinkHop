<?php

namespace App\Jobs;

use App\Models\Link;
use App\Models\LinkClick;
use App\Services\GeoIpService;
use App\Services\ProxyDetectionService;
use App\Services\UserAgentService;
use App\Support\ClickSource;
use App\Support\VisitorCountry;
use App\Support\VisitorHash;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/** Encrypted on the queue: the job carries the visitor's address, and the jobs table would hold it in the clear. */
class LogLinkClick implements ShouldBeEncrypted, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * What Cloudflare says about the visitor's country (VisitorCountry::header). Not promoted, like the next one: a job
     * queued by the version before has no such property, and only a default here fills the gap.
     */
    protected ?string $countryHeader = null;

    /** When the visitor came (Unix time). The worker may be hours behind; the visit still belongs to its own hour and day. */
    protected ?int $visitedAt = null;

    public function __construct(
        protected int $linkId,
        protected string $ip,
        protected ?string $referer,
        protected ?string $userAgent,
        // true when the redirect already added this visit to the link's count (links with a click limit)
        protected bool $counted = false,
        // which A/B variant (1-based) the redirect chose, null when the link has no split
        protected ?int $variant = null,
        // direct, qr or nfc (ClickSource), taken from ?src= on the short address
        protected string $source = ClickSource::DIRECT,
        ?string $countryHeader = null,
        ?int $visitedAt = null
    ) {
        $this->countryHeader = $countryHeader;
        $this->visitedAt = $visitedAt;
    }

    public function handle(GeoIpService $geoIp): void
    {
        $link = Link::find($this->linkId);
        // Crawlers and link-preview bots don't count as clicks (and must not keep
        // idle guest links alive).
        $agent = app(UserAgentService::class)->parse($this->userAgent);
        if (! $link || $agent['bot']) {
            return;
        }
        // Enrichment is best effort: a failing GeoIP or proxy lookup must never cost
        // the owner a click.
        $geoData = ['country' => null, 'country_name' => null, 'city' => null, 'region' => null, 'provider' => null];
        $proxyData = ['is_proxy' => false, 'type' => null, 'confidence' => 0];
        try {
            $geoData = array_merge($geoData, $geoIp->details($this->ip));
        } catch (\Throwable $e) {
            Log::warning('LogLinkClick geo lookup failed', ['link_id' => $link->id, 'error' => $e::class]);
        }
        $geoData = $this->withCountryHeader($geoData);
        try {
            $proxyData = array_merge($proxyData, app(ProxyDetectionService::class)->detect($this->ip));
        } catch (\Throwable $e) {
            Log::warning('LogLinkClick proxy lookup failed', ['link_id' => $link->id, 'error' => $e::class]);
        }
        if ($this->countryHeader === VisitorCountry::TOR) {
            $proxyData = ['is_proxy' => true, 'type' => 'tor', 'confidence' => 100];
        }
        $visitedAt = $this->visitedAt === null ? now() : Carbon::createFromTimestamp($this->visitedAt, config('app.timezone'));
        try {
            // The count comes first: it is what lasts, the row below is deleted after 30 days (clicks:purge).
            if (! $this->counted) {
                $link->increment('clicks');
            }
            if ($link->last_clicked_at === null || $visitedAt->gt($link->last_clicked_at)) {
                $link->last_clicked_at = $visitedAt;
                $link->saveQuietly();
            }
            LinkClick::create([
                'link_id' => $link->id,
                'referer' => self::fit($this->referer),
                'visitor_hash' => VisitorHash::daily($this->ip, $this->userAgent, $visitedAt),
                'source' => in_array($this->source, ClickSource::ALLOWED, true) ? $this->source : ClickSource::DIRECT,
                'in_app' => $agent['in_app'],
                'country' => $geoData['country'],
                'country_name' => $geoData['country_name'],
                'city' => $geoData['city'],
                'region' => $geoData['region'],
                'isp' => $geoData['provider'],
                'is_proxy' => $proxyData['is_proxy'],
                'proxy_type' => $proxyData['type'],
                'proxy_confidence' => $proxyData['confidence'],
                'user_agent' => self::fit($this->userAgent ?? 'unknown'),
                'variant' => $this->variant,
                'clicked_at' => $visitedAt,
            ]);
            Cache::put('queue:heartbeat', now()->toDateTimeString(), now()->addMinutes(5));
        } catch (\Throwable $e) {
            Log::warning('LogLinkClick failed', ['link_id' => $link->id, 'error' => $e->getMessage()]);
        }
    }

    /** A header as the column takes it: whole characters, at most 255. A longer one made MariaDB refuse the row. */
    private static function fit(?string $value): ?string
    {
        return $value === null ? null : mb_substr(mb_scrub($value, 'UTF-8'), 0, 255);
    }

    /** Cloudflare's country wins; the city, region and name of the local database only stay when they are in that country. */
    private function withCountryHeader(array $geo): array
    {
        $code = VisitorCountry::code($this->countryHeader);
        if ($code === null || $code === $geo['country']) {
            return $geo;
        }

        return ['country' => $code, 'country_name' => \Locale::getDisplayRegion('-'.$code, 'en') ?: null, 'city' => null, 'region' => null] + $geo;
    }
}
