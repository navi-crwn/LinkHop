<?php

namespace App\Models;

use App\Support\ClientNetwork;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class IpWatchlist extends Model
{
    protected $table = 'ip_watchlist';

    protected $fillable = [
        'ip_address',
        'user_id',
        'reason',
        'notes',
        'attempt_count',
        'last_attempt_at',
    ];

    protected $casts = [
        'last_attempt_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** The entry for this connection: the same IPv4 address, or one inside the same IPv6 /64. */
    public static function covering(?string $ip): ?self
    {
        return ClientNetwork::rows(static::query(), $ip)->first();
    }

    public static function addOrUpdate(string $ip, ?int $userId = null, string $reason = 'Suspicious activity'): self
    {
        $watchlist = static::covering($ip);
        if ($watchlist) {
            $watchlist->increment('attempt_count');
            $watchlist->update(['last_attempt_at' => now()]);
        } else {
            $watchlist = static::create([
                'ip_address' => $ip,
                'user_id' => $userId,
                'reason' => $reason,
                'last_attempt_at' => now(),
            ]);
        }

        return $watchlist;
    }
}
