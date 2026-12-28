<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * A cache on the way (a CDN, the proxy of an office) may keep an answer that is `public`, and also a 301 without any
 * Cache-Control: Symfony takes that header off a 301. If such an answer sets cookies, the next visitor gets the
 * session of the first one. So a public answer sets no cookie, and an answer with cookies and no policy is `private`:
 * the visitor's own browser still keeps the redirect, a shared cache does not.
 */
class NoCookieInSharedCaches
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        if ($response->headers->getCookies() === []) {
            return $response;
        }
        if ($response->headers->hasCacheControlDirective('public')) {
            $response->headers->remove('Set-Cookie');
        } elseif (! $response->headers->has('Cache-Control')) {
            $response->headers->set('Cache-Control', 'private');
        }

        return $response;
    }
}
