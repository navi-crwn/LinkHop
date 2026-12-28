<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Who counts as one visitor for a limit or a ban. An IPv4 address counts whole. An IPv6 connection has a whole /64
 * (2^64 addresses) to itself, so its first 64 bits count: otherwise every request can come from a fresh address.
 * An IPv4 address written the IPv6 way (::ffff:203.0.113.9) is that IPv4 address.
 *
 * Every limiter, ban lookup and ban write goes through here. Counting visitors (App\Support\VisitorHash) does not.
 */
final class ClientNetwork
{
    /** "203.0.113.9" or "2001:db8:1:2::/64". Also reads what a ban row may hold: an address, that same form, or 16 hex digits and /64. */
    public static function key(?string $ip): string
    {
        $ip = strtolower(trim((string) $ip));
        if (preg_match('#^([0-9a-f]{16})/64$#', $ip, $m)) {
            $packed = hex2bin($m[1].str_repeat('0', 16));
        } else {
            $packed = @inet_pton(preg_replace('#/64$#', '', $ip));
        }
        if ($packed === false || strlen($packed) === 4) {
            return $ip;
        }
        if (str_starts_with($packed, str_repeat("\0", 10)."\xFF\xFF")) {
            return (string) inet_ntop(substr($packed, 12));
        }

        return inet_ntop(substr($packed, 0, 8).str_repeat("\0", 8)).'/64';
    }

    /** The key for a counter or a cache entry: keyed like VisitorHash, so no address is written down. The same value as before for IPv4. */
    public static function hash(?string $ip): string
    {
        return substr(hash_hmac('sha256', self::key($ip), (string) config('app.key')), 0, 40);
    }

    /**
     * The rows whose ip_address is in the network of $ip, however it was written down. Only the rows of the same provider
     * block are read, through the index on the column: with and without leading zeros.
     */
    public static function rows(Builder $query, ?string $ip): Collection
    {
        $key = self::key($ip);
        if (! str_ends_with($key, '/64')) {
            return $query->whereIn('ip_address', array_unique([$key, '::ffff:'.$key, (string) $ip]))->get();
        }
        $packed = inet_pton(substr($key, 0, -3));
        [, $first, $second] = unpack('n2', $packed);

        return $query->where(fn ($q) => $q->where('ip_address', 'like', dechex($first).':'.($second ? dechex($second).':' : '').'%')
            ->orWhere('ip_address', 'like', sprintf('%04x:%04x:', $first, $second).'%')
            ->orWhere('ip_address', bin2hex(substr($packed, 0, 8)).'/64'))->get()
            ->filter(fn ($row) => self::key($row->ip_address) === $key)->values();
    }

    /** One spelling per address: an IPv4 address written the IPv6 way becomes that IPv4 address. */
    public static function address(string $ip): string
    {
        $key = self::key($ip);

        return str_ends_with($key, '/64') ? (string) inet_ntop((string) inet_pton($ip)) : $key;
    }
}
