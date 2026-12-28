<?php

use App\Models\Link;
use App\Models\User;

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

test('every counted text has a form for every number, in every language', function () use ($languages) {
    foreach ($languages as $locale) {
        app()->setLocale($locale);
        $texts = json_decode(file_get_contents(lang_path("$locale.json")), true);
        foreach (array_keys($texts) as $key) {
            if (! str_contains($key, '|') || ! str_contains($key, ':count')) {
                continue;
            }
            foreach ([0, 1, 2, 5, 11, 21, 1200] as $n) {
                $text = counted($key, $n);
                expect($text)->not->toContain('|')->not->toContain('{')->not->toContain('[')->not->toBe('');
                // a number that is not one must be in the text
                if ($n > 1) {
                    expect($text)->toContain(num($n));
                }
            }
        }
    }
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
