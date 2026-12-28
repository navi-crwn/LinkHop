<?php

namespace App\Models\Concerns;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Folders and tags that are named instead of picked (the API's `folder`, a CSV import). Two of the same name can no
 * longer be made on their pages, but accounts from before that rule may have them, so every caller has to agree on
 * which one a name means: the one written exactly like it, otherwise in any case, and of several the oldest.
 */
trait FoundByName
{
    public static function named(int $userId, string $name): ?static
    {
        $found = static::query()->where('user_id', $userId)
            ->where(fn ($q) => $q->where('name', $name)->orWhereRaw('LOWER(name) = ?', [mb_strtolower($name)]))
            ->orderBy('id')->get();

        return $found->firstWhere('name', $name) ?? $found->first();
    }

    /** The one with this name, made when there is none. The user's row is locked, so parallel requests make one, not two. */
    public static function namedOrNew(int $userId, string $name): static
    {
        return static::named($userId, $name) ?? DB::transaction(function () use ($userId, $name) {
            User::whereKey($userId)->lockForUpdate()->value('id');

            return static::named($userId, $name) ?? static::create(['user_id' => $userId, 'name' => $name]);
        });
    }
}
