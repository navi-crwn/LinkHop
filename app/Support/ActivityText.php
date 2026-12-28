<?php

namespace App\Support;

/**
 * An activity log entry in the reader's language. Entries are stored in English, in one table shared with the hub, so the
 * rows that are already there can be read too. A text that is not known here is shown as it was stored.
 */
class ActivityText
{
    /** What the app writes, longest first where one starts like another. :name and :count are what follows. */
    public const ENTRIES = [
        'Created link via API: :name', 'Created link: :name', 'Deleted link via API: :name', 'Deleted link: :name', 'Updated link :name',
        'Created folder: :name', 'Updated folder: :name', 'Deleted folder: :name', 'Created tag: :name', 'Updated tag: :name', 'Deleted tag: :name',
        'Imported :count links from a CSV file', 'Claimed :count guest link(s) made before signing in',
        'Bulk move: :count link(s)', 'Bulk tag: :count link(s)', 'Bulk activate: :count link(s)', 'Bulk deactivate: :count link(s)',
        'Added a webhook for :name', 'Made a new secret for the webhook to :name', 'Deleted the webhook to :name',
        // the hub's own entries
        'Changed profile photo', 'Created password', 'Changed password', 'Updated profile: :name', 'Suspended by :name', 'Reinstated by :name',
    ];

    /** What was changed (LinkController::describeChanges) => the word the dashboard uses for it. */
    public const WORDS = [
        'fields' => [
            'slug' => 'Slug', 'destination' => 'Destination', 'status' => 'Link status', 'redirect type' => 'Redirect type', 'folder' => 'Folder', 'title' => 'Title',
            'expires' => 'Expires at', 'starts' => 'Starts at', 'click limit' => 'Click limit', 'fallback' => 'Fallback', 'content warning' => 'Content warning',
        ],
        'changes' => [
            'warning reason updated' => 'warning reason updated', 'social preview updated' => 'social preview updated', 'routing rules updated' => 'routing rules updated',
            'A/B split updated' => 'A/B split updated', 'app links updated' => 'app links updated', 'tags updated' => 'tags updated',
            'password set' => 'password set', 'password removed' => 'password removed', 'password changed' => 'password changed', 'QR colours' => 'QR colours',
        ],
        'values' => [
            'none' => 'None', 'never' => 'Never', 'at once' => 'At once', 'active' => 'Active', 'inactive' => 'Inactive', 'sensitive' => 'Sensitive content', 'adult' => 'Adult 18+',
        ],
    ];

    public static function translate(string $text): string
    {
        if (app()->getLocale() === 'en') {
            return $text;
        }
        $admin = '';
        if (preg_match('/^(.*) \(by an admin: (\S+)\)$/su', $text, $m)) {
            [$text, $admin] = [$m[1], ' '.__('(by an admin: :name)', ['name' => $m[2]])];
        }
        foreach (self::ENTRIES as $entry) {
            $pattern = str_replace(['\:name', '\:count'], ['(?<name>.+)', '(?<count>\d+)'], preg_quote($entry, '/'));
            if (preg_match('/^'.$pattern.'$/su', $text, $m)) {
                $name = $entry === 'Updated link :name' ? self::changes($m['name']) : ($m['name'] ?? '');

                return __($entry, ['name' => $name, 'count' => $m['count'] ?? '']).$admin;
            }
        }

        return $text.$admin;
    }

    /** "summer: destination: https://a → https://b, tags updated": the words of the app, not what the member typed. */
    private static function changes(string $text): string
    {
        foreach (['fields' => '(?=: )', 'changes' => '(?= #|, |$)', 'values' => '(?= →|, |$)'] as $kind => $after) {
            $words = implode('|', array_map(fn ($word) => preg_quote($word, '/'), array_keys(self::WORDS[$kind])));
            $text = (string) preg_replace_callback('/(?<=: |, |→ )('.$words.')'.$after.'/u', fn ($m) => __(self::WORDS[$kind][$m[1]]), $text);
        }

        return $text;
    }
}
