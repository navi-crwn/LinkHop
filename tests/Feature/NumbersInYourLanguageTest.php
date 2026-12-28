<?php

use App\Models\Link;
use App\Models\User;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Lang;

/** Every language file, without the English one. */
$languages = ['en', 'id', 'de', 'es', 'fr', 'ja', 'pt-BR', 'ru', 'zh-CN'];

test('a number is written the way the reader writes it', function () {
    foreach (['en' => '1,234', 'de' => '1.234', 'id' => '1.234'] as $locale => $expected) {
        app()->setLocale($locale);
        expect(num(1234))->toBe($expected);
    }
    app()->setLocale('de');
    expect(counted(':count click|:count clicks', 1234))->toBe('1.234 Klicks');
});

test('one of something is not written as several', function () {
    foreach ([
        'en' => ['1 click', '2 clicks', '1 country', '1 unique visitor'],
        'de' => ['1 Klick', '2 Klicks', '1 Land', '1 eindeutiger Besucher'],
        'es' => ['1 clic', '2 clics', '1 país', '1 visitante único'],
        'pt-BR' => ['1 clique', '2 cliques', '1 país', '1 visitante único'],
        'ru' => ['1 клик', '2 клика', '1 страна', '1 уникальный посетитель'],
    ] as $locale => [$one, $two, $country, $visitor]) {
        app()->setLocale($locale);
        expect(counted(':count click|:count clicks', 1))->toBe($one)
            ->and(counted(':count click|:count clicks', 2))->toBe($two)
            ->and(counted(':count country|:count countries', 1))->toBe($country)
            ->and(counted(':count unique visitor|:count unique visitors', 1))->toBe($visitor);
    }
});

test('every counted text says the right number, in every language', function (string $locale) {
    // the sentences the pages ask for, and those in the language file (some come from packages)
    $keys = array_filter(array_keys(json_decode(file_get_contents(lang_path("$locale.json")), true)), fn (string $k) => str_contains($k, '|') && ! str_starts_with($k, 'Optional.'));
    foreach ([resource_path('views'), app_path(), base_path('packages/bio')] as $folder) {
        foreach (File::allFiles($folder) as $file) {
            $code = $file->getContents();
            preg_match_all("/(?<!function )\b(?:trans_choice|counted)\(\s*'((?:[^'\\\\]|\\\\.)*)'/", $code, $m);
            $keys = [...$keys, ...array_map(stripslashes(...), $m[1])];
            // another way of writing it would slip past this test (helpers.php defines counted() itself)
            $calls = preg_match_all('/(?<!function )\b(?:trans_choice|counted)\(/', preg_replace('#//.*|/\*.*?\*/#', '', $code));
            expect($file->getFilename() === 'helpers.php' ? count($m[1]) : $calls)->toBe(count($m[1]), $file->getPathname());
        }
    }
    app()->setLocale($locale);
    foreach (array_unique($keys) as $key) {
        expect(Lang::hasForLocale($key, $locale))->toBeTrue("{$locale}: {$key}");
        foreach ([0, 1, 2, 5, 11, 21, 1200] as $n) {
            $text = counted($key, $n, ['folder' => 'F', 'path' => 'P']);
            expect($text)->not->toMatch('/[|{}\[\]]|:count/')->not->toBe('');
            // Any number but one is in the text itself. Without a form for 0 the sentence would say "1 link".
            if ($n !== 1 && str_contains($key, ':count')) {
                expect(str_contains($text, num($n)))->toBeTrue("{$locale}, {$n}: {$text}");
            }
        }
    }
})->with($languages);

test('Russian has its own endings for 1, 2 and 5, also for 21', function () {
    app()->setLocale('ru');
    $say = fn (int $n) => counted('{1} You can make 1 more link today.|[0,*] You can make :count more links today.', $n);
    expect([$say(0), $say(1), $say(2), $say(5), $say(21)])->toBe(array_map(fn ($w) => "Сегодня можно создать ещё {$w}.", ['0 ссылок', '1 ссылку', '2 ссылки', '5 ссылок', '21 ссылку']));
});

test('no page formats a number in English for everybody', function () {
    $found = [];
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(resource_path('views'), FilesystemIterator::SKIP_DOTS)) as $file) {
        if (preg_match('/number_format\(|toLocaleString\(\)/', file_get_contents($file->getPathname()))) {
            $found[] = $file->getFilename();
        }
    }
    expect($found)->toBe([]);
});

test('the dashboard and the link page write one click and many clicks right', function () {
    $user = User::factory()->create(['email_verified_at' => now()]);
    foreach (['one' => 1, 'many' => 12345] as $slug => $clicks) {
        Link::insert(['user_id' => $user->id, 'slug' => $slug, 'target_url' => 'https://example.com', 'clicks' => $clicks, 'created_at' => now(), 'updated_at' => now()]);
    }
    $page = $this->actingAs($user)->get(route('dashboard', ['lang' => 'de']))->assertOk();
    $page->assertSee('12.345')->assertDontSee('12,345')->assertSee('>Klick<', false)->assertSee('>Klicks<', false);
});
