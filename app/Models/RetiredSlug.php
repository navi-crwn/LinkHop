<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A name (slug) no link has any more, held until `reusable_after`, so nobody can take over a link that is still
 * shared somewhere and send its visitors elsewhere:
 *  - the name of an expired guest link: held for everybody, and visitors get an "expired" page instead of a 404;
 *  - a name a member freed by deleting the link or giving it another name: held for everybody else;
 *  - a name freed with a deleted account: held for everybody. Nothing of the account is kept, only the name.
 *  - a name freed while a moderator's decision stood on the link (LinkModeration): held for everybody, its owner too.
 * A link an admin or the abuse scan removes is not held.
 */
class RetiredSlug extends Model
{
    public $timestamps = false;

    protected $fillable = ['slug', 'user_id', 'guest', 'retired_at', 'reusable_after'];

    protected $casts = [
        'user_id' => 'integer',
        'guest' => 'boolean',
        'retired_at' => 'datetime',
        'reusable_after' => 'datetime',
    ];

    /** The name of an expired guest link. */
    public static function retire(string $slug): void
    {
        static::keep($slug, null, true);
    }

    /** A name freed by its owner; null when the account goes away too. */
    public static function hold(string $slug, ?int $userId): void
    {
        static::keep($slug, $userId, false);
    }

    /** The account is gone: its names stay held, without saying whose they were. */
    public static function forgetOwner(int $userId): void
    {
        static::where('user_id', $userId)->update(['user_id' => null]);
    }

    /** Whether this name is held, for anybody but its last owner. */
    public static function isBlocked(string $slug, ?int $userId = null): bool
    {
        $held = static::held($slug);

        return $held !== null && ($userId === null || $held->user_id !== $userId);
    }

    public static function wasGuestLink(string $slug): bool
    {
        return (bool) static::held($slug)?->guest;
    }

    public static function message(): string
    {
        return __('A link with this name was removed recently. Choose another name.');
    }

    private static function held(string $slug): ?self
    {
        return static::where('slug', strtolower($slug))->where('reusable_after', '>', now())->first();
    }

    private static function keep(string $slug, ?int $userId, bool $guest): void
    {
        static::updateOrCreate(['slug' => strtolower($slug)], [
            'user_id' => $userId,
            'guest' => $guest,
            'retired_at' => now(),
            'reusable_after' => now()->addDays((int) config('shortener.retired_slug_days', 90)),
        ]);
    }
}
