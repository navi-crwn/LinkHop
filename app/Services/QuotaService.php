<?php

namespace App\Services;

use App\Models\Link;
use App\Models\User;
use App\Support\ClientNetwork;
use Carbon\CarbonInterface;
use Closure;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class QuotaService
{
    /** Whether this connection may make another guest link. Asking changes nothing: countGuestLink() counts the ones made. */
    public function checkGuestLimits(string $ip): bool
    {
        foreach ($this->guestCounters($ip) as $key => [$max]) {
            if ((int) Cache::get($key) >= $max) {
                return false;
            }
        }

        return true;
    }

    /** Called once for every link a guest made. */
    public function countGuestLink(string $ip): void
    {
        foreach ($this->guestCounters($ip) as $key => [, $until]) {
            // add() first: a counter that does not exist yet cannot be raised on the database cache store
            Cache::add($key, 0, $until);
            Cache::increment($key);
        }
    }

    /** @return array<string, array{0: int, 1: CarbonInterface}> cache key => [limit, when the counter starts over] */
    private function guestCounters(string $ip): array
    {
        $ip = ClientNetwork::key($ip);
        $limits = config('limits');

        return [
            "quota:ip:minute:{$ip}:".now()->format('YmdHi') => [(int) $limits['ip']['creates_per_minute'], now()->addMinute()],
            "quota:guest:day:{$ip}:".now()->format('Ymd') => [min((int) $limits['ip']['creates_per_day'], (int) $limits['guest']['max_links_per_day']), now()->endOfDay()],
            "quota:guest:week:{$ip}" => [(int) $limits['guest']['max_total_links'], now()->addDays(7)],
        ];
    }

    /** What an account can have only so many of, and the config key (limits.user) that says how many. */
    public const COLLECTIONS = ['folders' => 'max_folders', 'tags' => 'max_tags'];

    public function checkUserLimits(int $userId): bool
    {
        return $this->remainingFor($userId) > 0;
    }

    /**
     * Run $create (the insert of one link) only while the account is within its limits, and
     * return what it returned, or null when the account is over. The check and the insert share
     * one transaction that first locks the user's row, so two requests for the last free slot
     * take turns: the second one counts the first one's link. Keep $create to the insert itself.
     *
     * @template T
     *
     * @param  Closure(): T  $create
     * @return T|null
     */
    public function createWithinLimits(int $userId, Closure $create): mixed
    {
        return $this->locked($userId, fn () => $this->checkUserLimits($userId) ? $create() : null);
    }

    /**
     * Switch links back on, as many as the active-link cap leaves room for. $switch gets that number and runs under the
     * same lock as a create. Someone already over the cap keeps every link that is on; the room is then 0.
     *
     * @template T
     *
     * @param  Closure(int): T  $switch
     * @return T
     */
    public function activateWithinLimits(int $userId, Closure $switch): mixed
    {
        return $this->locked($userId, fn () => $switch($this->activeRoom($userId)));
    }

    /**
     * Add one folder or tag ($what is a key of COLLECTIONS) while the account is under its cap; null when it is not.
     *
     * @template T
     *
     * @param  Closure(): T  $create
     * @return T|null
     */
    public function addWithinCap(int $userId, string $what, Closure $create): mixed
    {
        return $this->locked($userId, fn () => $this->collectionRoom($userId, $what) > 0 ? $create() : null);
    }

    /** How many more folders or tags the account may add. */
    public function collectionRoom(int $userId, string $what): int
    {
        return max(0, $this->collectionMax($what) - DB::table($what)->where('user_id', $userId)->count());
    }

    public function collectionMax(string $what): int
    {
        return (int) config('limits.user.'.self::COLLECTIONS[$what]);
    }

    /** The sentence for someone who is at the cap of folders or tags. */
    public function collectionMessage(string $what): string
    {
        return $what === 'folders'
            ? __('Your account has reached its limit of :max folders. Delete one you no longer use first.', ['max' => $this->collectionMax($what)])
            : __('Your account has reached its limit of :max tags. Delete one you no longer use first.', ['max' => $this->collectionMax($what)]);
    }

    /** The sentence for someone who switches a link on with no room left. */
    public function activeMessage(): string
    {
        return __('Your account can have :max links switched on. Switch off or delete some first.', ['max' => (int) config('limits.user.max_active_links')]);
    }

    /** How many more links the account may create right now (today's allowance and the active-link cap, whichever is smaller). */
    public function remainingFor(int $userId): int
    {
        return max(0, min((int) config('limits.user.max_links_per_day') - $this->createdToday($userId), $this->activeRoom($userId)));
    }

    /** How many more links may be switched on. */
    public function activeRoom(int $userId): int
    {
        $active = Link::where('user_id', $userId)->where('status', Link::STATUS_ACTIVE)->count();

        return max(0, (int) config('limits.user.max_active_links') - $active);
    }

    /**
     * Links the account made today, deleted ones included. Links that came another way (guest links claimed today) are
     * in the table but not in the counter, so the larger of the two counts.
     */
    public function createdToday(int $userId): int
    {
        $counted = (int) DB::table('link_day_counts')->where('user_id', $userId)->where('day', today()->toDateString())->value('created');

        return max($counted, $this->rowsToday($userId));
    }

    /** One more link made today (called for every new link of an account, see Link::booted). */
    public function countCreated(int $userId): void
    {
        $day = ['user_id' => $userId, 'day' => today()->toDateString()];
        // The first link of the day starts from what is there, the new one included: links made before the counter existed count too.
        if (DB::table('link_day_counts')->insertOrIgnore($day + ['created' => $this->rowsToday($userId)]) === 0) {
            DB::table('link_day_counts')->where($day)->increment('created');
        }
    }

    private function rowsToday(int $userId): int
    {
        return Link::where('user_id', $userId)->whereDate('created_at', today())->count();
    }

    private function locked(int $userId, Closure $work): mixed
    {
        return DB::transaction(function () use ($userId, $work) {
            User::whereKey($userId)->lockForUpdate()->value('id');

            return $work();
        });
    }
}
