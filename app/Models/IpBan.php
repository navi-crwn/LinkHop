<?php

namespace App\Models;

use App\Support\ClientNetwork;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class IpBan extends Model
{
    use HasFactory;

    protected $fillable = [
        'ip_address',
        'reason',
        'expires_at',
    ];

    protected $casts = [
        'expires_at' => 'datetime',
    ];

    /** The cache key CheckIpBan reads; everything that changes a ban forgets this same key. */
    public static function cacheKey(string $ip): string
    {
        return 'ip-ban:'.ClientNetwork::hash($ip);
    }

    /**
     * The ban that covers this address: the same IPv4 address, or for IPv6 any ban inside the same /64. A ban stored as one
     * full IPv6 address (all bans before this) therefore holds for the whole connection it was given to.
     */
    public static function covering(?string $ip): ?self
    {
        return ClientNetwork::rows(self::query(), $ip)->sortBy(fn (self $ban) => $ban->isExpired())->first();
    }

    public static function forgetCache(string $ip): void
    {
        Cache::forget(self::cacheKey($ip));
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && now()->greaterThan($this->expires_at);
    }
}
