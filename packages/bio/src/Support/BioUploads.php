<?php

namespace Hop\Bio\Support;

use App\Models\User;
use Hop\Bio\Models\BioLink;
use Hop\Bio\Models\BioPage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/**
 * Files uploaded for bio pages (avatars, backgrounds, thumbnails, icons, QR logos).
 * Duplicated pages share files, so a file is only deleted once nothing refers to it (isUsed).
 */
class BioUploads
{
    /** Where a page, a block or a version (BioHop, when it shares the database) can name a file. */
    private const TABLES = ['bio_pages', 'bio_links', 'bio_revisions'];

    /** The shape of a stored page favicon: a file uploadImage() put under bio-images/, never an address. */
    public const FAVICON = '#^bio-images/[A-Za-z0-9._-]+$#';

    /** @return array<int, string|null> */
    public static function ofPage(BioPage $bioPage): array
    {
        $files = [$bioPage->avatar_url, $bioPage->background_image, $bioPage->favicon, $bioPage->qr_settings['image'] ?? null, $bioPage->qr_settings['logo_url'] ?? null];
        foreach ($bioPage->links()->get(['thumbnail_url', 'custom_icon', 'content']) as $link) {
            array_push($files, ...self::ofLink($link));
        }

        return $files;
    }

    /** @return array<int, string|null> */
    public static function ofLink(BioLink $link): array
    {
        return [$link->thumbnail_url, $link->custom_icon, $link->content];
    }

    /** @return array<int, string|null> */
    public static function ofUser(User $user): array
    {
        return $user->bioPages()->get()->flatMap(fn (BioPage $page) => self::ofPage($page))->all();
    }

    /** Delete each upload that no page or block refers to any more. */
    public static function deleteUnused(iterable $paths): void
    {
        foreach ($paths as $path) {
            self::deleteIfUnused($path);
        }
    }

    public static function deleteIfUnused(?string $path): void
    {
        $path = preg_replace('#^/?storage/#', '', trim((string) $path));
        if (preg_match('#^(avatars|bio-images|bio-thumbnails|bio-icons|qr-logos)/[A-Za-z0-9._-]+$#D', $path) && ! self::isUsed($path)) {
            Storage::disk('public')->delete($path);
        }
    }

    /**
     * Whether any page, block or version names this file, on whatever account and in whatever form: a path, an address
     * with or without a query, HTML, or JSON. Every text column is read, and a doubtful case counts as used.
     */
    public static function isUsed(string $path): bool
    {
        // Without the folder: JSON writes its slash \/ (which ends in / too) and an encoded address %2F. "_" also matches
        // any character in LIKE, which can only keep a file, never delete one.
        $name = basename($path);
        foreach (self::TABLES as $table) {
            $columns = self::textColumns($table);
            if ($columns === []) {
                // no table to read: only the versions may be missing (BioHop has them, this package does not)
                if ($table === 'bio_revisions') {
                    continue;
                }

                return true;
            }
            if (DB::table($table)->where(fn ($q) => $q->whereAny($columns, 'like', '%/'.$name.'%')->orWhereAny($columns, 'like', '%2F'.$name.'%'))->exists()) {
                return true;
            }
        }

        return false;
    }

    /** @return list<string> the columns of a table that can hold a file's name (JSON is longtext on MariaDB, text on SQLite) */
    private static function textColumns(string $table): array
    {
        return array_values(array_map(fn (array $c) => $c['name'], array_filter(
            Schema::getColumns($table),
            fn (array $c) => (bool) preg_match('/char|text|json/i', (string) $c['type_name']),
        )));
    }
}
