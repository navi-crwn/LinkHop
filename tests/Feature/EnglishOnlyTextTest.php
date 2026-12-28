<?php

use App\Models\Folder;
use App\Models\Link;
use App\Models\LinkClick;
use App\Models\Tag;
use App\Models\User;
use App\Support\ActivityText;
use Hop\Ui\Locales;
use Illuminate\Support\Facades\DB;
use Tests\Support\EnglishText;

/*
| Text that is typed straight into a view, a script or a controller is English for everybody. These tests find it.
| When one fails: write the text as __('...') and add it to all nine lang/*.json files. Only a name, a technical word, or a
| page no member or visitor sees belongs in the list below, with the reason.
*/

/** @return array<string, true|list<string>> path => true (the whole file or folder) or the texts that may stay */
function englishOnPurpose(): array
{
    return [
        // The people who run the site read these, not members or visitors.
        'resources/views/admin-retired.blade.php' => true,
        'resources/views/emails/admin-notification.blade.php' => true,
        'app/Services/NotificationService.php' => true,
        'app/Support/ServerErrorAlert.php' => true,
        'app/Console/' => true,
        'app/Http/AdminMiddleware.php' => true,
        // One mail for the move to /l/, which ended on 27 November 2026.
        'resources/views/emails/short-link-migration.blade.php' => true,
        'app/Mail/ShortLinkMigrationNotice.php' => true,
        // The API answers in English, whoever calls it.
        'app/Http/Controllers/Api/' => true,
        'app/Http/Middleware/IdempotentRequest.php' => true,
        'app/Http/Middleware/VerifyHubRequest.php' => true,
        'app/Http/Controllers/QrController.php' => true,
        // The older bio pages, off by default: BioHop took over.
        'app/Bio/' => true,
        'app/Helpers/SocialUrlHelper.php' => true,
        'app/Services/LinkService.php' => ['Bio Link'],
        // For the moderation list in the control center; the owner reads LinkModeration::reason().
        'app/Support/LinkModeration.php' => ['Disabled by an admin', 'Marked as'],
        // Names of fields, headers and columns.
        'resources/views/api-docs.blade.php' => ['POST', 'url', 'alias', 'title', 'folder', 'password', 'Idempotency-Key', '429 Too Many Requests'],
        'resources/views/links-import.blade.php' => ['destination', 'slug', 'tags', 'folder'],
        'resources/views/components/utm-builder.blade.php' => ['placeholder="newsletter"', 'placeholder="email"'],
        'app/Http/Controllers/SettingsController.php' => ['Redirect Type', 'Password Protected', 'Total Clicks', 'Unique Visitors', 'Created At', 'Expires At', 'Last Clicked'],
        'app/Http/Controllers/ApiTokenController.php' => ['hel.ink URL Shortener', 'Bearer YOUR_API_TOKEN_HERE', 'Body', 'Data'],
        'app/Http/Controllers/LinkController.php' => ['Invalid format'],
        'app/Http/Controllers/AnalyticsController.php' => ['%Mobile%'],
        'app/Http/Controllers/RedirectController.php' => ['Refresh'],
        'app/Http/Middleware/SetLocale.php' => ['Cookie'],
        'app/Services/QuotaService.php' => ['Ymd'],
        'app/Support/Seo.php' => true,
        // Kept in English in the log and translated where it is shown (App\Support\ActivityText).
        'app/Http/Controllers/WebhookController.php' => ['Added a webhook for', 'Made a new secret for the webhook to', 'Deleted the webhook to'],
        'app/Http/Controllers/PublicLinkController.php' => ['| Used public link creation on'],
        // Sent to a server, or thrown and never shown.
        'app/Support/Webhooks.php' => ['This is a test event from LinkHop.'],
        'app/Services/PinnedFetch.php' => ['The address is not allowed.', 'The page answered'],
        // Names of apps, people and folders in an example.
        'app/Services/UserAgentService.php' => true,
        'app/Support/LinkImport.php' => ['Campaigns'],
        'resources/views/partials/home-experience.blade.php' => ['launch', 'helena', 'Ada', 'Lovelace', 'HOP Studio', 'HopCafe', 'Ada Lovelace', 'curl', 'webhook'],
        'resources/views/components/application-logo.blade.php' => ['alt="LinkHop logo"'],
        'resources/views/vendor/mail/html/header.blade.php' => ['alt="Laravel Logo"'],
        // Credit lines the licences ask for.
        'resources/views/partials/marketing-footer.blade.php' => ['navi-crwn · MIT License ·', 'IP Geolocation by DB-IP'],
        // The framework's words, compared with and not shown.
        'resources/views/errors/403.blade.php' => ['Forbidden', 'This action is unauthorized.'],
        // An e-mail address with a tag in it, a key on the keyboard, and a card that has its own nine languages.
        'resources/views/pages/contact.blade.php' => ['support .ink'],
        'resources/js/hop-hero.js' => ['Home'],
        'resources/js/qr/card-text.js' => true,
    ];
}

/** @return array<string, string> */
function translationsOf(string $code): array
{
    return json_decode((string) file_get_contents(base_path("lang/{$code}.json")), true, flags: JSON_THROW_ON_ERROR);
}

/** @return list<string> the English a reader finds in a page that was asked for in Japanese */
function englishOnPage(string $html): array
{
    // An arrow in an Alpine attribute ("() => {") ends the tag for the parser, so those attributes go first.
    $html = (string) preg_replace('/\s(?:x-[\w:.-]+|@[\w:.-]+|:[\w-]+)="[^"]*"/', ' ', $html);
    $dom = new DOMDocument;
    @$dom->loadHTML('<?xml encoding="utf-8"?>'.$html, LIBXML_NOERROR);
    $xpath = new DOMXPath($dom);
    $found = [];
    $skip = 'ancestor-or-self::*[self::script or self::style or self::svg or self::code or self::pre or self::noscript or self::template or @lang or contains(@class, "font-mono")][not(self::html)]';
    foreach ($xpath->query('//body//text()[not('.$skip.')]') as $node) {
        $found[] = $node->nodeValue;
    }
    foreach ($xpath->query('//body//*[not('.$skip.')]/@*[name()="title" or name()="aria-label" or name()="placeholder" or name()="alt"]') as $node) {
        $found[] = $node->nodeValue;
    }
    // A label with a Japanese letter in it is translated; names such as "Chrome" and the member's own words may stay, and so
    // do "newsletter" and "email", the examples in the UTM fields: they are values that go into an address.
    $names = ['natsu', 'navi-crwn', 'your@email.com', 'IP Geolocation by DB-IP', '429 Too Many Requests', 'newsletter', 'email'];
    $found = array_filter($found, fn ($text) => ! preg_match('/[\p{Han}\p{Hiragana}\p{Katakana}]/u', $text) && EnglishText::isEnglish(str_replace($names, '', $text)));

    return array_values(array_unique(array_map('trim', $found)));
}

test('no view, script or controller holds text that skips the translations', function () {
    EnglishText::$translated = array_fill_keys(array_keys(translationsOf('en')), true);
    $allowed = englishOnPurpose();
    $found = [];
    foreach (['resources/views', 'resources/js', 'app'] as $root) {
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(base_path($root), FilesystemIterator::SKIP_DOTS)) as $file) {
            $path = substr($file->getPathname(), strlen(base_path()) + 1);
            if (! preg_match('/\.(php|js)$/', $path)) {
                continue;
            }
            $rule = null;
            foreach ($allowed as $where => $texts) {
                if (str_starts_with($path, $where)) {
                    $rule = $texts;
                }
            }
            if ($rule === true) {
                continue;
            }
            $source = (string) file_get_contents($file->getPathname());
            foreach (str_ends_with($path, '.blade.php') ? EnglishText::inBlade($source) : EnglishText::inScript($source) as $hit) {
                if (! in_array(preg_replace('/^\d+: /', '', $hit), $rule ?? [], true)) {
                    $found[] = $path.':'.$hit;
                }
            }
        }
    }
    expect($found)->toBe([]);
});

test('the check finds text in every place it can hide', function () {
    EnglishText::$translated = ['Save changes' => true];
    $blade = <<<'BLADE'
        <h2 class="card">Edit link</h2>
        <input placeholder="Paste the address" aria-label="{{ __('Destination') }}">
        <button x-text="busy ? 'Saving now' : @js(__('Save'))">{{ $new ? 'Add a tag' : __('Edit') }}</button>
        <p>{{ __('Ends :when.', ['when' => 'Never']) }} hel.ink/l/launch <code>expires at</code></p>
        <x-field label="Save changes" />
        @section('title', 'Your links')
        BLADE;
    expect(EnglishText::inBlade($blade))->toBe([
        '1: Edit link', '2: placeholder="Paste the address"', '3: Add a tag', '3: Saving now', '4: Never', '6: Your links',
    ]);
    expect(EnglishText::inScript("toast('Link copied'); // Not this\nconsole.log('Not this');\nel.textContent = t.copied || 'Save changes';"))->toBe(['1: Link copied']);
});

test('every text the code asks for exists in all nine languages', function () {
    $asked = [];
    foreach (['resources/views', 'app', 'routes'] as $root) {
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(base_path($root), FilesystemIterator::SKIP_DOTS)) as $file) {
            preg_match_all('/(?:\b__|\btrans_choice|@lang)\(\s*(?:\'((?:[^\'\\\\]|\\\\.)*)\'|"((?:[^"\\\\$]|\\\\.)*)")\s*[,)]/s', (string) file_get_contents($file->getPathname()), $m, PREG_SET_ORDER);
            foreach ($m as $one) {
                $asked[] = isset($one[2]) ? stripcslashes($one[2]) : str_replace(["\\'", '\\\\'], ["'", '\\'], $one[1]);
            }
        }
    }
    // Reached through a variable: the activity log, the words of the click records, the reasons on the 403 page.
    array_push($asked, ...ActivityText::ENTRIES, ...array_merge(...array_map('array_values', array_values(ActivityText::WORDS))));
    array_push($asked, 'Mobile', 'Desktop', 'Tablet', 'Bot', 'Unknown', 'HTTP tool', 'Link preview', 'Other app', '(direct)', 'Activated', 'Claimed',
        'This account is suspended.', 'Sign-in ticket already used.', 'Unknown account.');
    $missing = [];
    $japanese = translationsOf('ja');
    foreach (Locales::codes() as $code) {
        $own = translationsOf($code);
        foreach (array_unique($asked) as $key) {
            // A text of the shared package (hop/ui) or a framework key (validation.in) is not in this app's files.
            $known = isset($own[$key]) || (! isset($japanese[$key]) && __($key, [], 'ja') !== $key) || preg_match('/^[a-z-]+\.[a-z_.]+$/', $key);
            if (! $known) {
                $missing[] = "{$code}: {$key}";
            }
        }
    }
    expect($missing)->toBe([]);
});

test('the nine language files have the same keys, and one way of saying "you" per language', function () {
    $english = translationsOf('en');
    // The privacy policy and the terms speak formal Indonesian; everything else says "kamu".
    $legal = file_get_contents(resource_path('views/pages/privacy.blade.php')).file_get_contents(resource_path('views/pages/terms.blade.php'));
    $wrong = [];
    foreach (Locales::codes() as $code) {
        $texts = translationsOf($code);
        expect(array_keys($texts))->toBe(array_keys($english), $code);
        foreach ($texts as $key => $text) {
            $bad = match ($code) {
                'id' => preg_match('/\bAnda\b/', $text) && ! str_contains($legal, str_replace("'", "\\'", $key)),
                // "Sie" can also mean "they" or "it"; a formal verb form or "Ihr" cannot.
                'de' => preg_match('/\b(Ihr|Ihre|Ihren|Ihrem|Ihrer|Ihres|Ihnen)\b|\b\w+en Sie\b|(?<=[a-zäöüß,] )Sie\b/u', $text),
                'es' => preg_match('/\b[Uu]sted(es)?\b/', $text),
                'fr' => preg_match('/\b([Tt]u|[Tt]on|[Tt]es|[Tt]oi)\b/u', $text),
                'pt-BR' => preg_match('/\b([Tt]eus?|[Tt]uas?)\b/', $text),
                'zh-CN' => str_contains($text, '您'),
                'ru' => preg_match('/(?<!\p{L})(ты|тебя|тебе|твой|твоя|твои|твоё)(?!\p{L})/iu', $text),
                default => false,
            };
            if ($bad) {
                $wrong[] = "{$code}: {$text}";
            }
        }
    }
    expect($wrong)->toBe([]);
});

test('a member who reads Japanese sees no English on any page', function (string $page) {
    $user = User::factory()->create(['name' => '田中', 'email' => 'tanaka@example.com']);
    $folder = Folder::create(['user_id' => $user->id, 'name' => '資料']);
    $tag = Tag::create(['user_id' => $user->id, 'name' => '夏']);
    $link = Link::create(['user_id' => $user->id, 'folder_id' => $folder->id, 'slug' => 'natsu', 'target_url' => 'https://example.com/natsu', 'status' => Link::STATUS_ACTIVE,
        'custom_title' => '夏の案内', 'expires_at' => now()->addDays(3), 'max_clicks' => 50]);
    $link->tags()->attach($tag);
    $agents = ['Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130.0 Safari/537.36', 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.0 Mobile/15E148 Safari/604.1', 'curl/8.5.0', 'facebookexternalhit/1.1'];
    foreach ($agents as $i => $agent) {
        LinkClick::create(['link_id' => $link->id, 'ip_address' => '203.0.113.'.$i, 'visitor_hash' => 'v'.$i, 'user_agent' => $agent, 'country' => ['JP', 'DE', null, 'US'][$i],
            'country_name' => ['Japan', 'Germany', null, 'United States'][$i], 'referer' => $i === 1 ? 'https://www.google.com/' : null, 'is_proxy' => $i === 2, 'clicked_at' => now()]);
    }
    foreach (['Created link: natsu', 'Updated link natsu: destination: https://example.com/a → https://example.com/b, tags updated', 'Bulk move: 2 link(s)', 'Changed password'] as $text) {
        DB::table('activity_logs')->insert(['user_id' => $user->id, 'action' => 'updated', 'model' => 'Link', 'description' => $text, 'created_at' => now(), 'updated_at' => now()]);
    }

    $html = $this->withUnencryptedCookie('hop_lang', 'ja')->actingAs($user)->get(str_replace('{link}', (string) $link->id, $page))->assertOk()->getContent();
    expect(englishOnPage($html))->toBe([]);
})->with(['/dashboard', '/links', '/links/{link}', '/links/{link}/edit', '/analytics', '/folders', '/tags', '/settings', '/qr-codes', '/links/import', '/api-docs', '/help', '/report-abuse']);

test('a visitor who reads Japanese sees no English on the page of a short link', function (array $columns, string $page = '/l/natsu') {
    $user = User::factory()->create();
    Link::create($columns + ['user_id' => $user->id, 'slug' => 'natsu', 'target_url' => 'https://example.com/natsu', 'status' => Link::STATUS_ACTIVE]);
    expect(englishOnPage($this->withUnencryptedCookie('hop_lang', 'ja')->get($page)->getContent()))->toBe([]);
})->with([
    'password' => [['password_hash' => 'x']],
    'warning' => [['content_warning' => 'adult']],
    'sensitive' => [['content_warning' => 'sensitive']],
    'not started' => [['starts_at' => '2030-01-01 10:00:00']],
    'ended' => [['expires_at' => '2026-01-01 10:00:00']],
    'switched off' => [['status' => Link::STATUS_INACTIVE]],
    'missing' => [[], '/l/no-such-link'],
    'check' => [[], '/check?url=https://hel.ink/l/natsu'],
    'about' => [[], '/about'],
    'features' => [[], '/features'],
    'faq' => [[], '/faq'],
    'privacy' => [[], '/privacy'],
    'terms' => [[], '/terms'],
    'status' => [[], '/status'],
    'contact' => [[], '/contact'],
]);

test('the activity log reads in the language of the page, old entries too', function () {
    app()->setLocale('id');
    expect(ActivityText::translate('Created link: summer → https://example.com/a'))->toBe('Membuat tautan: summer → https://example.com/a')
        ->and(ActivityText::translate('Updated link summer: destination: https://a.example → https://b.example, tags updated, password set'))
        ->toBe('Mengubah tautan summer: Tujuan: https://a.example → https://b.example, tag diubah, kata sandi dipasang')
        ->and(ActivityText::translate('Bulk move: 12 link(s)'))->toBe('Memindahkan 12 tautan sekaligus')
        ->and(ActivityText::translate('Deleted link: summer (by an admin: root@example.com)'))->toBe('Menghapus tautan: summer (oleh admin: root@example.com)')
        // Something this version does not know, from the hub or from years ago, is shown as it was written.
        ->and(ActivityText::translate('Connected a passkey'))->toBe('Connected a passkey');
    app()->setLocale('en');
    expect(ActivityText::translate('Created link: summer'))->toBe('Created link: summer');
});

test('every entry the app writes to the activity log is one the page can translate', function () {
    $unknown = [];
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(app_path(), FilesystemIterator::SKIP_DOTS)) as $file) {
        preg_match_all('/ActivityLog::log\(\s*\'\w+\',\s*\'\w+\',\s*[^,]+,\s*(["\'])((?:(?!\1).)*)\1/s', (string) file_get_contents($file->getPathname()), $m);
        foreach ($m[2] as $text) {
            $start = trim(preg_split('/\{?\$/', $text)[0]);
            if ($start === '' || array_filter(ActivityText::ENTRIES, fn ($entry) => str_starts_with($entry, $start)) === []) {
                $unknown[] = $text;
            }
        }
    }
    expect($unknown)->toBe([]);
});

test('a country is named in the language of the page', function () {
    app()->setLocale('id');
    expect(country_name('DE'))->toBe('Jerman')->and(country_name('ZA'))->toBe('Afrika Selatan')->and(country_name(null))->toBe('Tidak diketahui')
        ->and(country_name('ZZZ'))->toBe('ZZZ')->and(country_flag('CI'))->not->toContain("title=\"Cote d'");
    app()->setLocale('en');
    expect(country_name('US'))->toBe('United States');
});

test('a short date has the order of the language of the page', function () {
    $date = now()->setDateTime(2026, 12, 28, 10, 36);
    foreach (['en' => 'Dec 28', 'id' => '28 Des', 'ja' => '12月28日', 'zh-CN' => '12月28日', 'pt-BR' => '28 de dez.'] as $code => $text) {
        app()->setLocale($code);
        expect(local_date($date))->toBe($text);
    }
    expect(local_date($date, 'MMMdHm'))->toContain('10:36');
});

test('the status of a link is not called the status of the service', function () {
    $user = User::factory()->create();
    $link = Link::create(['user_id' => $user->id, 'slug' => 'haru', 'target_url' => 'https://example.com', 'status' => Link::STATUS_ACTIVE]);

    // "Status" alone is the name of the page about the service, in the footer and the menu.
    foreach (['ja' => 'リンクの状態', 'zh-CN' => '链接状态'] as $locale => $label) {
        $this->actingAs($user)->withUnencryptedCookie('hop_lang', $locale)->get(route('links.edit', $link))->assertOk()
            ->assertSee('<label class="label" for="status">'.$label.'</label>', false);
    }
});
