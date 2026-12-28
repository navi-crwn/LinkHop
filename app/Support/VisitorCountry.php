<?php

namespace App\Support;

use Illuminate\Http\Request;

/**
 * The country Cloudflare puts on a request (CF-IPCountry). It costs no lookup and the address goes nowhere. It is only
 * believed when the request came through a trusted proxy (TRUSTED_PROXIES); otherwise a visitor could have typed it.
 */
class VisitorCountry
{
    /** Cloudflare's code for the Tor network. */
    public const TOR = 'T1';

    /** The header as it is: a two-letter country, TOR, or null when there is none or Cloudflare does not know (XX). */
    public static function header(Request $request): ?string
    {
        if (! $request->isFromTrustedProxy()) {
            return null;
        }
        $code = strtoupper(trim((string) $request->headers->get('CF-IPCountry')));

        return $code !== 'XX' && preg_match('/^([A-Z]{2}|T1)$/', $code) ? $code : null;
    }

    public static function code(?string $header): ?string
    {
        return $header === self::TOR ? null : $header;
    }
}
