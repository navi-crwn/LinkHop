<?php

namespace App\Support;

use App\Models\AbuseFlag;
use App\Models\Link;
use App\Models\LinkFlagScope;
use App\Services\GuestLinkPolicy;
use Hop\Safety\LinkSafety;
use Illuminate\Database\Eloquent\Builder;

/**
 * What a moderator (or abuse:scan) decided about a link, and what that means for its owner. The decision is a row in the
 * shared abuse_flags table, with the same actions BioHop uses:
 *
 *   disabled  switched off by abuse:scan. Deleted by the purge after 30 days, as always.
 *   held      switched off by an admin. No purge takes it.
 *   marked    marked by an admin as adult or sensitive; signals holds which.
 *
 * While the row stands (it is not dismissed) the owner cannot undo it. A dismissed row keeps the scan away from the
 * addresses and signals it was about, and from nothing else.
 */
final class LinkModeration
{
    private const LEVELS = [Link::WARNING_NONE => 0, Link::WARNING_SENSITIVE => 1, Link::WARNING_ADULT => 2];

    /** Whatever an admin dismissed: these are looked at every time. */
    private const NEVER_DISMISSED = ['blacklisted', 'csam'];

    /** abuse:scan and links:sweep-phishing have different words for the same look of an address. */
    private const SHAPE = ['phishing_shape', 'kit_host', 'kit_path', 'random_path', 'tracking_params', 'random_subdomain', 'risky_tld'];

    // ---- decisions ----

    /** An admin switches a link off. $wasOn: whether its owner had it on (null: as it is now). */
    public static function hold(Link $link, ?bool $wasOn = null): void
    {
        $wasOn ??= $link->status === Link::STATUS_ACTIVE;
        $link->forceFill(['status' => Link::STATUS_INACTIVE])->save();
        if (self::isOwnersOwn($link) || AbuseFlag::locks('link', $link->id)) {
            return;
        }
        $flag = AbuseFlag::create([
            'subject_type' => 'link', 'subject_id' => $link->id, 'user_id' => $link->user_id, 'score' => 100, 'signals' => [],
            'action' => AbuseFlag::ACTION_HELD, 'status' => AbuseFlag::STATUS_CONFIRMED, 'summary' => 'Disabled by an admin',
        ]);
        self::note($flag, $link->destinations(), [], $wasOn ? 'on' : 'off');
    }

    /**
     * An admin lifts what was decided: the link goes back on, unless its owner had it off before the moderator did, and
     * every finding on it counts as dismissed. $asItIs: the admin looked at the link itself, so the findings are
     * dismissed for the addresses it has now too.
     */
    public static function lift(Link $link, bool $asItIs = true): void
    {
        $lock = self::standingLock($link->id);
        $before = $lock ? LinkFlagScope::find($lock->id)?->before : null;
        self::dismissFindings($link, $asItIs);
        if ($before !== 'off') {
            $link->forceFill(['status' => Link::STATUS_ACTIVE])->save();
        }
    }

    public static function dismissFindings(Link $link, bool $asItIs = true): void
    {
        $destinations = $asItIs ? array_values($link->destinations()) : [];
        $signals = $asItIs ? self::localSignals($link) : [];
        foreach (AbuseFlag::where('subject_type', 'link')->where('subject_id', $link->id)->where('action', '!=', AbuseFlag::ACTION_MARKED)->get() as $flag) {
            $flag->update(['status' => AbuseFlag::STATUS_DISMISSED]);
            if ($asItIs) {
                self::note($flag, $destinations, $signals);
            }
        }
        // a guest link behind the warning page is let through with it
        GuestLinkPolicy::release($link);
    }

    /** An admin marks a link as adult or sensitive. A new mark replaces the one before. $before: what its owner had chosen. */
    public static function mark(Link $link, string $level, ?string $before = null): void
    {
        $before ??= $link->content_warning ?? Link::WARNING_NONE;
        if ($old = self::standingMark($link->id)) {
            $before = LinkFlagScope::find($old->id)?->before ?? $before;
            $old->update(['status' => AbuseFlag::STATUS_DISMISSED]);
        }
        $link->forceFill(['content_warning' => $level])->save();
        if (self::isOwnersOwn($link)) {
            return;
        }
        $flag = AbuseFlag::create([
            'subject_type' => 'link', 'subject_id' => $link->id, 'user_id' => $link->user_id, 'score' => 0, 'signals' => [$level],
            'action' => AbuseFlag::ACTION_MARKED, 'status' => AbuseFlag::STATUS_CONFIRMED, 'summary' => 'Marked as '.$level.' by an admin',
        ]);
        self::note($flag, [], [], $before);
    }

    /** An admin takes the mark off: the link gets $to, or what its owner had chosen before the mark. */
    public static function unmark(Link $link, ?string $to = null): void
    {
        $mark = self::standingMark($link->id);
        $to ??= ($mark ? LinkFlagScope::find($mark->id)?->before : null) ?? Link::WARNING_NONE;
        $mark?->update(['status' => AbuseFlag::STATUS_DISMISSED]);
        $link->forceFill(['content_warning' => $to])->save();
    }

    // ---- what stands ----

    public static function standingLock(int $linkId): ?AbuseFlag
    {
        return self::standing($linkId)->whereIn('action', AbuseFlag::LOCKING)->latest('id')->first();
    }

    public static function standingMark(int $linkId): ?AbuseFlag
    {
        return self::standing($linkId)->where('action', AbuseFlag::ACTION_MARKED)->latest('id')->first();
    }

    /** The least the link's content warning may be: "none" when no moderator marked it. */
    public static function markLevel(?int $linkId): string
    {
        $level = $linkId ? (self::standingMark($linkId)?->signals[0] ?? Link::WARNING_NONE) : Link::WARNING_NONE;

        return isset(self::LEVELS[$level]) ? $level : Link::WARNING_NONE;
    }

    public static function isLower(string $warning, string $mark): bool
    {
        return (self::LEVELS[$warning] ?? 0) < self::LEVELS[$mark];
    }

    /** Whether a decision stands on the link: then its name is not free again when the owner gives it up. */
    public static function stands(Link $link): bool
    {
        return self::standing($link->id)->whereIn('action', [...AbuseFlag::LOCKING, AbuseFlag::ACTION_MARKED])->exists();
    }

    /**
     * The links in a list that a moderator or the scan switched off, with the reason for the owner.
     *
     * @param  iterable<int>  $ids
     * @return array<int, string>
     */
    public static function reasonsFor(iterable $ids): array
    {
        return AbuseFlag::where('subject_type', 'link')->whereIn('subject_id', collect($ids)->all())->whereIn('action', AbuseFlag::LOCKING)
            ->where('status', '!=', AbuseFlag::STATUS_DISMISSED)->orderBy('id')->get()
            ->mapWithKeys(fn (AbuseFlag $flag) => [(int) $flag->subject_id => self::reason($flag)])->all();
    }

    /** What the owner reads. An admin's own note stays in the admin's log. */
    public static function reason(AbuseFlag $flag): string
    {
        $signals = $flag->signals ?? [];
        $has = fn (string ...$any) => array_intersect($any, $signals) !== [];

        return match (true) {
            $flag->action === AbuseFlag::ACTION_HELD => __('A moderator switched it off because it goes against the rules.'),
            $has('blacklisted') => __('An address in it is on our block list.'),
            $has('phishing', 'phishing_keywords', 'phishing_shape', 'brand_spoof', 'kit_host', 'page_text') => __('It looks like a page that steals passwords or codes.'),
            $has('malware', 'executable_download', 'tunnel_host', 'dangerous_scheme') => __('An address in it can harm visitors.'),
            $has('gambling', 'scam') => __('It looks like gambling or a scam.'),
            default => __('Our safety check switched it off.'),
        };
    }

    // ---- what a dismissal covers ----

    /**
     * Whether a finding was about these addresses and signals already. A row from before the scopes says only its
     * signals and the host in its summary, so it covers that host with those signals.
     *
     * @param  list<string>  $destinations  the addresses the signals come from
     * @param  list<string>  $signals
     */
    public static function covers(AbuseFlag $flag, array $destinations, array $signals): bool
    {
        $scope = LinkFlagScope::find($flag->id);
        $known = self::families([...($flag->signals ?? []), ...($scope?->signals ?? [])]);
        if (array_diff(self::families($signals), $known) !== []) {
            return false;
        }
        if ($scope !== null) {
            return array_diff(self::hashes($destinations), $scope->destinations) === [];
        }
        if (! preg_match('/ -> ([^\s\/\[]+)/', (string) $flag->summary, $m)) {
            return true;
        }

        return collect($destinations)->every(fn (string $url) => app(LinkSafety::class)->host($url) === $m[1]);
    }

    /** Whether an admin dismissed exactly this. A block list hit and child abuse material are never dismissed for good. */
    public static function isDismissed(string $type, int $id, array $destinations, array $signals): bool
    {
        return array_intersect(self::NEVER_DISMISSED, $signals) === []
            && AbuseFlag::where('subject_type', $type)->where('subject_id', $id)->where('status', AbuseFlag::STATUS_DISMISSED)
                ->where('action', '!=', AbuseFlag::ACTION_MARKED)->get()
                ->contains(fn (AbuseFlag $flag) => self::covers($flag, $destinations, $signals));
    }

    /** Adds to what a finding covers; $before is written once. */
    public static function note(AbuseFlag $flag, array $destinations, array $signals = [], ?string $before = null): void
    {
        $scope = LinkFlagScope::firstOrNew(['flag_id' => $flag->id]);
        $scope->destinations = array_values(array_unique([...($scope->destinations ?? []), ...self::hashes($destinations)]));
        $scope->signals = array_values(array_unique([...($scope->signals ?? []), ...$signals]));
        $scope->before ??= $before;
        $scope->save();
    }

    /** @return list<string> a keyed hash per address: a finding never holds the address itself */
    public static function hashes(array $destinations): array
    {
        return array_values(array_unique(array_map(
            fn (string $url) => substr(hash_hmac('sha256', Link::normalizeUrl($url), (string) config('app.key')), 0, 32),
            array_values($destinations),
        )));
    }

    /** @return list<string> */
    private static function families(array $signals): array
    {
        return array_values(array_unique(array_map(fn (string $s) => match (true) {
            in_array($s, self::SHAPE, true) => 'shape',
            $s === 'phishing_keywords' => 'phishing',
            default => $s,
        }, $signals)));
    }

    /** @return list<string> what the rules inside the app (no outside lookups) see in the link now */
    private static function localSignals(Link $link): array
    {
        $signals = [];
        foreach ($link->destinations() as $field => $url) {
            $signals = [...$signals, ...app(LinkSafety::class)->assess($url, $field === 'target_url' ? $link->safetyText() : '')['signals']];
        }

        return array_values(array_unique($signals));
    }

    private static function standing(int $linkId): Builder
    {
        return AbuseFlag::where('subject_type', 'link')->where('subject_id', $linkId)->where('status', '!=', AbuseFlag::STATUS_DISMISSED);
    }

    /** The links of HOP's owner are not under moderation. */
    private static function isOwnersOwn(Link $link): bool
    {
        return (bool) $link->user?->isOwner();
    }
}
