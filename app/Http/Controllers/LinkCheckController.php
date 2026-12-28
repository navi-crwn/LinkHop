<?php

namespace App\Http\Controllers;

use App\Models\Link;
use App\Support\AbSplit;
use App\Support\WhatsAppRotator;
use Hop\Bio\Models\BioPage;
use Hop\Safety\LinkSafety;
use Illuminate\Http\Request;

/**
 * Public "where does this link go?" page: resolves a hel.ink short link
 * without redirecting or counting a click.
 */
class LinkCheckController extends Controller
{
    public function __invoke(Request $request, LinkSafety $safety)
    {
        $input = is_string($request->query('url')) ? trim($request->query('url')) : '';
        if ($input === '') {
            return view('link-check', ['input' => '', 'result' => null]);
        }

        return view('link-check', ['input' => $input, 'result' => $this->resolve($input, $safety)]);
    }

    private function resolve(string $input, LinkSafety $safety): array
    {
        // Both the app host (APP_URL) and the public host (PUBLIC_URL) are ours.
        $ownHosts = array_unique([preg_replace('/^www\./', '', strtolower((string) parse_url(config('app.url'), PHP_URL_HOST))), strtolower(public_host())]);
        $path = $input;
        if (preg_match('#^https?://#i', $input) || preg_match('#^[^/\s]+\.[^/\s]+(?:/|$)#', $input)) {
            $url = parse_url(preg_match('#^https?://#i', $input) ? $input : 'https://'.$input);
            $host = strtolower($url['host'] ?? '');
            if (! in_array(preg_replace('/^www\./', '', $host), $ownHosts, true)) {
                return ['type' => 'foreign', 'host' => $host];
            }
            $path = $url['path'] ?? '';
        }
        $path = trim(strtok($path, '?#') ?: '', '/');

        if (preg_match('#^b/([A-Za-z0-9]+)$#', $path, $m)) {
            if (! bio_enabled()) {
                return ['type' => 'missing', 'slug' => $path];
            }
            $page = BioPage::where('slug', strtolower($m[1]))->where('is_published', true)->withCount(['links' => fn ($q) => $q->where('is_active', true)])->first();

            return $page && ! $page->user?->isSuspended()
                ? ['type' => 'bio', 'page' => $page]
                : ['type' => 'missing', 'slug' => $path];
        }

        // hel.ink/l/{slug} is the link's form; the old hel.ink/{slug} is still understood.
        $path = preg_replace('#^l/#', '', $path);
        $link = $path !== '' ? Link::where('slug', $path)->first() : null;
        if (! $link) {
            return ['type' => 'missing', 'slug' => $path];
        }
        $state = match (true) {
            $link->user?->isSuspended() => 'suspended',
            // the same test, in the same order, as the short link itself
            default => $link->visitorBlock() ?? 'active',
        };
        // A link that does not open keeps its destination private too: not yet, no longer, or switched off. One that ran
        // out may send its visitors to a fallback page instead; that address is public, the short link leads there.
        if ($state !== 'active') {
            $fallback = in_array($state, ['expired', 'limit'], true) && ! $link->isGuestExpired() && preg_match('#^https?://#i', (string) $link->fallback_url)
                ? $safety->host($link->fallback_url) : null;

            return ['type' => 'link', 'link' => $link, 'state' => $state, 'protected' => false, 'hidden' => true, 'fallback' => $fallback];
        }
        // Never reveal where a password-protected link points.
        if ($link->requiresPassword()) {
            return ['type' => 'link', 'link' => $link, 'state' => $state, 'protected' => true];
        }
        $signals = $safety->assess($link->target_url, implode(' ', array_filter([$link->custom_title, $link->custom_description])), remote: true)['signals'];
        // Routing rules and the A/B split send some visitors, or all, to another address: those are checked and shown too.
        $others = $this->otherAddresses($link);
        foreach ($others as $i => $url) {
            // the outside block lists are asked about the first few only, so the page stays quick
            $signals = [...$signals, ...$safety->assess($url, '', remote: $i < 5)['signals']];
        }
        $signals = array_values(array_unique($signals));

        return [
            'type' => 'link',
            'link' => $link,
            'state' => $state,
            'protected' => false,
            'host' => $safety->host($link->target_url),
            'others' => $others,
            'signals' => $signals,
            'blocked' => array_values(array_intersect($signals, config('safety.block_categories', []))),
        ];
    }

    /** @return list<string> where a visitor can end up besides the link's own address, in the order the link looks at them */
    private function otherAddresses(Link $link): array
    {
        // a WhatsApp rotator ignores both (RedirectController)
        if (WhatsAppRotator::active($link)) {
            return [];
        }

        return collect([...(array) $link->routing_rules, ...AbSplit::variants($link)])
            ->map(fn ($row) => is_array($row) ? (string) ($row['url'] ?? '') : '')
            ->filter(fn (string $url) => preg_match('#^https?://#i', $url) && $url !== $link->target_url)
            ->unique()->values()->all();
    }
}
