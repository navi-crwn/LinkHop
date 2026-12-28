<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * The work on one confirmed CSV import. Everything goes through conditional UPDATEs in the database, so it holds with
 * every cache store: only one request can work on an import, and each row is finished exactly once.
 */
class LinkImportRun extends Model
{
    /** A request that says nothing for this long is gone, and the next one may take over. Renewed with every row. */
    public const LEASE_SECONDS = 60;

    protected $guarded = [];

    protected $casts = [
        'allow_duplicates' => 'boolean',
        'last_line' => 'integer',
        'created' => 'integer',
        'skipped' => 'array',
        'running_until' => 'datetime',
        'finished_at' => 'datetime',
    ];

    public static function of(int $userId, string $token): ?self
    {
        return static::where('user_id', $userId)->where('token', $token)->first();
    }

    /** Take the import for this request, or null when another request is working on it or it is finished. */
    public static function claim(int $userId, string $token, bool $allowDuplicates): ?self
    {
        static::query()->insertOrIgnore([
            'user_id' => $userId, 'token' => $token, 'allow_duplicates' => $allowDuplicates,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $worker = Str::random(32);
        $taken = static::where('user_id', $userId)->where('token', $token)->whereNull('finished_at')
            ->where(fn ($q) => $q->whereNull('running_until')->orWhere('running_until', '<', now()))
            ->update(['worker' => $worker, 'running_until' => now()->addSeconds(self::LEASE_SECONDS)]);

        return $taken === 1 ? static::of($userId, $token) : null;
    }

    /** A row is finished: created, or skipped for a reason. False when another request has taken over: undo the row and stop. */
    public function finishRow(int $line, ?string $skipped = null): bool
    {
        $skips = $this->skipped ?? [];
        if ($skipped !== null) {
            $skips[$line] = $skipped;
        }
        $created = $this->created + ($skipped === null ? 1 : 0);
        $saved = static::whereKey($this->id)->where('worker', $this->worker)->where('last_line', '<', $line)->update([
            'last_line' => $line, 'created' => $created, 'skipped' => json_encode($skips),
            'running_until' => now()->addSeconds(self::LEASE_SECONDS),
        ]);

        return $saved === 1;
    }

    /** Let go of the import: finished, or stopped on the way (the next request goes on from last_line). */
    public function release(bool $finished): void
    {
        static::whereKey($this->id)->where('worker', $this->worker)
            ->update(['worker' => null, 'running_until' => null, 'finished_at' => $finished ? now() : null]);
    }

    public function isRunning(): bool
    {
        return $this->finished_at === null && $this->running_until !== null && $this->running_until->isFuture();
    }

    /**
     * What the page shows: how many links were made, and every skipped row with its reason in the reader's language.
     *
     * @param  list<array<string, mixed>>|null  $rows  the checked rows, while they are still kept
     * @return array{created: int, skipped: list<array{line: int, destination: string, reason: string}>}
     */
    public function result(?array $rows): array
    {
        $destinations = array_column($rows ?? [], 'destination', 'line');
        $skipped = [];
        foreach ($this->skipped ?? [] as $line => $reason) {
            $skipped[] = ['line' => (int) $line, 'destination' => (string) ($destinations[$line] ?? ''), 'reason' => __($reason)];
        }

        return ['created' => $this->created, 'skipped' => $skipped];
    }
}
