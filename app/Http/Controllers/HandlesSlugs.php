<?php

namespace App\Http\Controllers;

use App\Models\Link;
use App\Models\RetiredSlug;
use App\Support\ReservedSlugs;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

trait HandlesSlugs
{
    /** @param  ?int  $ownerId  whose link it is: a member may take back a name they freed themselves */
    protected function prepareSlug(?string $slug, ?Link $ignore = null, ?int $ownerId = null): string
    {
        $normalized = $this->ensureSlugAvailable($slug, $ignore, $ignore?->user_id ?? $ownerId);

        return $normalized ?? $this->generateUniqueSlug();
    }

    protected function ensureSlugAvailable(?string $slug, ?Link $ignore = null, ?int $ownerId = null): ?string
    {
        $slug = $this->normalizeSlug($slug);
        if (! $slug) {
            return null;
        }
        // A link keeps the slug it already has, even if that word became reserved later.
        if ($slug !== $ignore?->slug && $this->isReservedSlug($slug)) {
            throw ValidationException::withMessages([
                'slug' => __('This slug is reserved.'),
            ]);
        }
        $exists = Link::query()
            ->where('slug', $slug)
            ->when($ignore, fn ($query) => $query->where('id', '!=', $ignore->id))
            ->exists();
        if ($exists) {
            throw ValidationException::withMessages([
                'slug' => __('This slug is already taken.'),
            ]);
        }
        if ($slug !== $ignore?->slug && RetiredSlug::isBlocked($slug, $ownerId)) {
            throw ValidationException::withMessages(['slug' => RetiredSlug::message()]);
        }

        return $slug;
    }

    protected function generateUniqueSlug(?int $length = null): string
    {
        $length = $length ?? config('shortener.random_slug_length', 6);
        do {
            $slug = Str::random($length);
        } while ($this->isReservedSlug($slug) || Link::where('slug', $slug)->exists() || RetiredSlug::isBlocked($slug));

        return $slug;
    }

    protected function normalizeSlug(?string $slug): ?string
    {
        return $slug ? Str::of($slug)->lower()->toString() : null;
    }

    protected function isReservedSlug(string $slug): bool
    {
        return ReservedSlugs::isReserved($slug);
    }
}
