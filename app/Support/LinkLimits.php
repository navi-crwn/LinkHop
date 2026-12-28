<?php

namespace App\Support;

use App\Models\Link;
use App\Services\LinkHopSafety;
use Carbon\CarbonInterface;
use Hop\Safety\EncryptedNoteLink as NoteAddress;
use Hop\Safety\LinkSafety;

/**
 * The three limits a link can carry (a click limit, a start time and a fallback address) and the checks that
 * go with them, shared by the dashboard form and the API so both say the same thing.
 */
class LinkLimits
{
    /** @return array<string, array<int, mixed>> */
    public static function rules(): array
    {
        return [
            'max_clicks' => ['nullable', 'integer', 'min:1', 'max:10000000'],
            'starts_at' => ['nullable', 'date'],
            'fallback_url' => ['nullable', 'url', 'max:2000'],
        ];
    }

    /** Why a fallback address cannot be used, or null when it is fine. */
    public static function fallbackProblem(?string $url, ?Link $link = null): ?string
    {
        if (blank($url)) {
            return null;
        }
        if (self::pointsAtShortLinks($url)) {
            return __('The fallback address cannot be another short link: it could send visitors in a circle.');
        }
        if ($problem = self::hostProblem($url, $link)) {
            return __($problem);
        }

        $reason = app(LinkSafety::class)->rejectionReason($url);

        return $reason === null ? null : __($reason);
    }

    /**
     * Why the host of a web address cannot be a destination, or null when it is fine: a name without a dot ("nope")
     * is no address on the internet, only a word that got https:// in front of it. Numbers that stand for an IP
     * address, IPv6 and localhost are left to the private-address rule (LinkHopSafety), and an install that allows
     * private destinations may use the short names of its own network. An address the link already has is never
     * refused, so older links can still be edited.
     */
    public static function hostProblem(?string $url, ?Link $link = null): ?string
    {
        if (! preg_match('~^https?:[/\\\\]*(?:[^/\\\\?#@]*@)?(\[|[^/\\\\?#]*)~i', trim((string) $url), $m) || $m[1] === '[') {
            return null;
        }
        $host = rtrim((string) NoteAddress::normalizeHost((string) preg_replace('/:\d*$/', '', $m[1])), '.');
        if (str_contains($host, '.') || $host === 'localhost' || LinkHopSafety::ipv4($host) !== null
            || config('shortener.allow_private_destinations') || self::alreadyOn($link, (string) $url)) {
            return null;
        }

        return 'This is not a complete web address. Check that the ending is there, like .com or .id.';
    }

    /** True when the saved link already has this address, in any of its address fields. */
    public static function alreadyOn(?Link $link, string $url): bool
    {
        return $link !== null && in_array(trim($url), [
            $link->target_url,
            $link->fallback_url,
            ...array_column(array_filter((array) $link->routing_rules, 'is_array'), 'url'),
            ...array_column(array_filter((array) $link->ab_variants, 'is_array'), 'url'),
        ], true);
    }

    /** True for an address on this site's short-link path, in any case. */
    public static function pointsAtShortLinks(string $url): bool
    {
        $parts = parse_url(trim($url));
        $ours = strtolower((string) parse_url(public_url(''), PHP_URL_HOST));
        $host = strtolower((string) ($parts['host'] ?? ''));

        return $ours !== '' && str_replace('www.', '', $host) === str_replace('www.', '', $ours)
            && str_starts_with(strtolower($parts['path'] ?? ''), '/l/');
    }

    /** The dates a link can hold, first and last. The database stops in January 2038 (a timestamp of 32 bits) and has nothing before 1970. */
    public const DATES = ['2000-01-01 00:00:00', '2037-12-31 23:59:59'];

    /**
     * Why a start or end date cannot be saved, or null when it is fine. Whether it is a date at all is the rule's job. A
     * date the link already has is never refused, so older links can still be edited.
     */
    public static function dateProblem(mixed $date, ?CarbonInterface $saved = null): ?string
    {
        $time = is_string($date) ? strtotime($date) : false;
        if ($time === false || ($time >= strtotime(self::DATES[0]) && $time <= strtotime(self::DATES[1]))
            || ($saved && $saved->copy()->startOfMinute()->timestamp === $time - $time % 60)) {
            return null;
        }

        return __('Choose a date between 2000 and the end of 2037.');
    }

    /** Expiry has to come after the start. */
    public static function orderProblem(mixed $startsAt, mixed $expiresAt): ?string
    {
        if (blank($startsAt) || blank($expiresAt) || is_array($startsAt) || is_array($expiresAt)) {
            return null;
        }

        return strtotime((string) $expiresAt) <= strtotime((string) $startsAt)
            ? __('The end date has to come after the start date.') : null;
    }
}
