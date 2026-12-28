<?php

use Hop\Ui\Format;
use Illuminate\Support\Facades\DB;

if (! function_exists('public_url')) {
    /**
     * A URL on the public host (PUBLIC_URL, default APP_URL): short links, bio
     * pages, QR codes, og:url, the sitemap. public_url('l/abc') → https://hel.ink/l/abc.
     */
    function public_url(string $path = ''): string
    {
        $base = (string) config('shortener.public_url');
        $path = ltrim($path, '/');

        return $path === '' ? $base : $base.'/'.$path;
    }
}
if (! function_exists('public_host')) {
    /** The public host without www., for display next to slug inputs (hel.ink). */
    function public_host(): string
    {
        return preg_replace('/^www\./', '', (string) parse_url(public_url(), PHP_URL_HOST));
    }
}
if (! function_exists('hub_url')) {
    /** A URL on the hub (HOP ID, hub.hel.ink): hub_url('settings') → https://hub.hel.ink/settings. */
    function hub_url(string $path = ''): string
    {
        $base = (string) config('hop.hub_url');
        $path = ltrim($path, '/');

        return $path === '' ? $base : $base.'/'.$path;
    }
}
if (! function_exists('asset_host_url')) {
    /**
     * An address for a file the app host serves (ASSET_URL, default APP_URL: /storage, /images, /brand, /build) that
     * works on any page, whichever host rendered it. A page at hel.ink/b/ or hel.ink/l/ would otherwise ask hel.ink for
     * "/storage/x.png" and get a 404. Absolute addresses (http, https, //host, data:, blob:) are returned unchanged.
     * asset_host_url('/storage/a.png') → https://link.hel.ink/storage/a.png.
     */
    function asset_host_url(?string $path): string
    {
        $path = trim((string) $path);
        if ($path === '' || preg_match('#^([a-z][a-z0-9+.-]*:|//)#i', $path)) {
            return $path;
        }
        $base = rtrim((string) (config('app.asset_url') ?: config('app.url')), '/');

        return $base.'/'.ltrim($path, '/');
    }
}
if (! function_exists('hub_asset_url')) {
    /**
     * A file the hub holds (profile photos live in the hub's public disk) as an address that works from this app.
     * Absolute addresses (the hub's own, Google's) are returned unchanged; a bare path ("avatars/a.png",
     * "/storage/avatars/a.png") is put on the hub host. hub_asset_url('avatars/a.png') → https://hub.hel.ink/storage/avatars/a.png.
     */
    function hub_asset_url(?string $path): string
    {
        $path = trim((string) $path);
        if ($path === '' || preg_match('#^([a-z][a-z0-9+.-]*:|//)#i', $path)) {
            return $path;
        }
        $path = preg_replace('#^/?(storage/)?#', '', $path);

        return hub_url('storage/'.$path);
    }
}
if (! function_exists('bio_enabled')) {
    /** Whether the hop/bio package is switched on (BIO_ENABLED). */
    function bio_enabled(): bool
    {
        return (bool) config('bio.enabled', false);
    }
}
if (! function_exists('country_flag')) {
    /** $alt only where the country's name does not stand next to the flag. */
    function country_flag(?string $countryCode, string $alt = ''): string
    {
        if (! $countryCode || strlen($countryCode) !== 2) {
            return '<span class="inline-block w-5 h-4" title="'.e(__('Unknown')).'">🌍</span>';
        }
        $code = strtolower($countryCode);
        $countryName = e(country_name(strtoupper($countryCode)));
        $localPath = public_path("images/flags/{$code}.svg");
        if (file_exists($localPath)) {
            $url = asset("images/flags/{$code}.svg");

            return '<img src="'.$url.'" 
                         width="20" 
                         height="15"
                         alt="'.e($alt).'"
                         title="'.$countryName.'"
                         class="inline-block rounded-sm"
                         style="border-radius: 2px;">';
        }

        // No flag file for this country: the code itself, never a picture from another host.
        return '<span class="inline-block rounded-sm bg-slate-200 px-1 text-[10px] font-semibold leading-4 text-slate-600 dark:bg-slate-700 dark:text-slate-200" title="'.$countryName.'">'.e(strtoupper($code)).'</span>';
    }
}
if (! function_exists('country_name')) {
    function country_name(?string $countryCode): string
    {
        if (! $countryCode || $countryCode === 'Unknown') {
            return __('Unknown');
        }
        // The names ICU has for every country, in the reader's language ("Tyskland" is not in a list of twenty).
        $name = preg_match('/^[A-Za-z]{2}$/', $countryCode) ? Locale::getDisplayRegion('-'.strtoupper($countryCode), app()->getLocale()) : false;

        return $name ?: $countryCode;
    }
}

if (! function_exists('click_label')) {
    /** A word our own click records use for a device, browser or source, in the reader's language; names stay as they are. */
    function click_label(int|string|null $value): string
    {
        $words = ['Mobile', 'Desktop', 'Tablet', 'Bot', 'Unknown', 'HTTP tool', 'Link preview', 'Other app', 'Other', '(direct)'];

        return in_array($value, $words, true) ? __($value) : (string) $value;
    }
}

if (! function_exists('sql_date_format')) {
    /**
     * Portable DATE_FORMAT(column, format) for MySQL/MariaDB and SQLite.
     * Supports the specifiers used in this app: %Y %m %d %H %i %s %u.
     */
    function sql_date_format(string $column, string $format): string
    {
        $driver = DB::connection()->getDriverName();
        if ($driver === 'sqlite') {
            // MySQL %u (week, Monday first) is %W in SQLite; %i (minutes) is %M.
            $format = strtr($format, ['%u' => '%W', '%i' => '%M']);

            return "strftime('".str_replace("'", "''", $format)."', {$column})";
        }

        return "DATE_FORMAT({$column}, '".str_replace("'", "''", $format)."')";
    }
}

if (! function_exists('csv_safe')) {
    /**
     * Prefix values that spreadsheets would evaluate as formulas (CSV injection).
     */
    function csv_safe(array $row): array
    {
        return array_map(fn ($v) => is_string($v) && preg_match('/^[=+\-@\t\r]/', $v) ? "'".$v : $v, $row);
    }
}

if (! function_exists('local_date')) {
    /** A date without its year, in the order the reader's language uses: "28 Dez.", "12月28日 10:36". Parts are ICU letters (MMMd, MMMdHm). */
    function local_date(DateTimeInterface $date, string $parts = 'MMMd'): string
    {
        $locale = app()->getLocale();
        $pattern = (new IntlDatePatternGenerator($locale))->getBestPattern($parts);

        return IntlDateFormatter::formatObject(IntlCalendar::fromDateTime(DateTime::createFromInterface($date), $locale), $pattern, $locale);
    }
}

if (! function_exists('default_mailbox')) {
    /**
     * The address config/mail.php uses when .env names none. hel.ink's own servers use the mailboxes at hel.ink. No other
     * server may write there or send its visitors there: its notices go to the owner, and visitors see the sender address.
     */
    function default_mailbox(string $name): string
    {
        $host = strtolower((string) parse_url((string) env('APP_URL', ''), PHP_URL_HOST));
        if ($host === 'hel.ink' || str_ends_with($host, '.hel.ink')) {
            return $name.'@hel.ink';
        }
        $sender = (string) env('MAIL_FROM_ADDRESS', 'hello@example.com');

        return $name === 'support' ? $sender : (string) (env('ADMIN_EMAIL') ?: env('SUPERADMIN_EMAIL') ?: $sender);
    }
}
if (! function_exists('with_support_address')) {
    /** A translated text that names support@hel.ink, with this install's own address in it. */
    function with_support_address(string $html): string
    {
        return str_replace('support@hel.ink', e((string) config('mail.addresses.support')), $html);
    }
}
if (! function_exists('num')) {
    /** A whole number the way the reader's language writes it: 1,200 in English, 1.200 in German, 1 200 in French. */
    function num(int|float|string|null $value): string
    {
        return Format::number($value);
    }
}
if (! function_exists('counted')) {
    /** A counted text with its number: counted(':count link|:count links', 1200) is "1.200 Links" in German. */
    function counted(string $key, int $count, array $replace = []): string
    {
        return trans_choice($key, $count, ['count' => num($count), ...$replace]);
    }
}
