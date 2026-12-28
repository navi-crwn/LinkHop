<?php

namespace App\Services;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\Psr7\FnStream;
use GuzzleHttp\Psr7\Utils;
use Hop\Safety\UrlGuard;
use Psr\Http\Message\ResponseInterface;
use RuntimeException;

/**
 * The curl option that makes an outbound request connect to exactly the addresses UrlGuard checked, so a host
 * that answers differently the second time (DNS rebinding) cannot lead the fetch to an internal address.
 * Callers keep redirects off, or check every hop the same way.
 */
final class PinnedFetch
{
    /**
     * @return array<int, array<int, string>> for the `curl` option of Guzzle or Http::withOptions()
     *
     * @throws RuntimeException when the address is not one we may fetch
     */
    public static function curl(string $url): array
    {
        $guard = app(UrlGuard::class);
        $target = $guard->resolve($url);
        if ($target === null) {
            throw new RuntimeException('The address is not allowed.');
        }

        return [CURLOPT_RESOLVE => $guard->curlResolve($target)];
    }

    /** What a title and a preview are read from. They stand in the head, so the rest of a large page is not fetched. */
    public const MAX_PAGE_BYTES = 512 * 1024;

    /**
     * The first MAX_PAGE_BYTES of a page, for its title and preview. Pinned like every fetch here, without redirects, and
     * cut off on the wire: a page that never ends costs the server no memory.
     *
     * @throws GuzzleException|RuntimeException when the page cannot be read, or its address is not one we may fetch
     */
    public static function page(string $url, int $timeout, string $userAgent): string
    {
        $html = '';
        $sink = FnStream::decorate(Utils::streamFor(''), ['write' => function (string $chunk) use (&$html): int {
            $html .= $part = substr($chunk, 0, self::MAX_PAGE_BYTES - strlen($html));

            return strlen($part); // fewer bytes than were offered: curl stops here
        }]);
        try {
            (new Client)->get($url, [
                'timeout' => $timeout, 'curl' => self::curl($url), 'verify' => true, 'allow_redirects' => false,
                'headers' => ['User-Agent' => $userAgent], 'sink' => $sink,
                'on_headers' => function (ResponseInterface $response): void {
                    if ($response->getStatusCode() >= 400) {
                        throw new RuntimeException('The page answered '.$response->getStatusCode().'.');
                    }
                },
            ]);
        } catch (GuzzleException $e) {
            if (strlen($html) < self::MAX_PAGE_BYTES) {
                throw $e;
            }
        }

        return $html;
    }
}
