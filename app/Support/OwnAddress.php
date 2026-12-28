<?php

namespace App\Support;

use App\Models\Link;

/** Reads an address somebody typed or pasted: is it one of ours, and which short link does it name? */
class OwnAddress
{
    /** The path without slashes, query and fragment ("l/abc", "b/me", "abc"), or null when the address is somebody else's. */
    public static function path(string $input): ?string
    {
        $input = trim($input);
        if (preg_match('#^https?://#i', $input) || preg_match('#^[^/\s]+\.[^/\s]+(?:/|$)#', $input)) {
            $url = parse_url(preg_match('#^https?://#i', $input) ? $input : 'https://'.$input) ?: [];
            if (! in_array(self::host($input), self::hosts(), true)) {
                return null;
            }
            $input = $url['path'] ?? '';
        }

        return trim(strtok($input, '?#') ?: '', '/');
    }

    /** The host of an address in small letters, without "www.". */
    public static function host(string $input): string
    {
        $host = parse_url(preg_match('#^https?://#i', $input) ? $input : 'https://'.$input, PHP_URL_HOST);

        return preg_replace('/^www\./', '', strtolower((string) $host));
    }

    /**
     * The name of the short link an address belongs to: /l/{name}, or the old /{name} when a link has that name (the
     * same path may be a page, like /about). As the link itself writes it; the name as typed when the link is gone.
     */
    public static function linkName(string $input): ?string
    {
        $path = self::path($input);
        if ($path === null || ! preg_match('#^(l/)?([A-Za-z0-9._-]{1,'.Link::SLUG_LENGTH.'})$#', $path, $m)) {
            return null;
        }

        return Link::where('slug', $m[2])->value('slug') ?? ($m[1] !== '' ? $m[2] : null);
    }

    /** Both the app host (APP_URL) and the public host (PUBLIC_URL) are ours. */
    private static function hosts(): array
    {
        return array_values(array_unique([self::host((string) config('app.url')), strtolower(public_host())]));
    }
}
