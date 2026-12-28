<?php

use App\Models\User;

/** The API page of the dashboard was English in every language; only the code samples stay as they are. */
function apiDocsTexts(): array
{
    preg_match_all("/__\\('((?:[^'\\\\]|\\\\.)*)'/", (string) file_get_contents(resource_path('views/api-docs.blade.php')), $found);

    return array_values(array_unique(array_map('stripslashes', $found[1])));
}

test('the API page is written in the chosen language', function (string $lang) {
    // Words that are the same in some languages.
    $same = ['Header', 'Headers', 'Error', 'Slug', 'No', 'Webhooks', 'ShareX', 'Limits', 'API', 'Status', 'Notes', 'cURL example', '301, 302 (default), 307 or 308'];
    $texts = array_diff(apiDocsTexts(), $same);
    expect(count($texts))->toBeGreaterThan(60);
    foreach ($texts as $text) {
        expect(trans($text, [], $lang))->not->toBe($text);
    }
    $page = $this->actingAs(User::factory()->create())->get('/api-docs?lang='.$lang)->assertOk();
    foreach (['Limits belong', 'Use LinkHop from ShareX, the command line or your own apps.', 'Create a token with a name', 'Destination URL.', 'Success<', 'Required<'] as $english) {
        $page->assertDontSee($english, false);
    }
    $page->assertSee('YOUR_API_TOKEN')->assertSee('curl -X POST', false)->assertSee('settings?scopes=link:create#api', false);
})->with(['id', 'de', 'es', 'fr', 'ja', 'pt-BR', 'ru', 'zh-CN']);

test('no text on the page is typed outside the translations', function () {
    $view = (string) file_get_contents(resource_path('views/api-docs.blade.php'));
    $view = preg_replace(['/<pre\b.*?<\/pre>/s', '/<code\b.*?<\/code>/s', '/@php.*?@endphp/s', '/\{\{.*?\}\}|\{!!.*?!!\}/s', '/<[^>]*>/s', '/^\s*@.*$/m', '/&\w+;/'], ' ', $view);
    preg_match_all('/[A-Za-z]{3,}(?: [A-Za-z]+)+/', $view, $left);
    expect($left[0])->toBe(['Too Many Requests']); // the name of HTTP status 429
});

test('the sidebar and the top bar are in the chosen language', function (string $lang) {
    $user = User::factory()->create();
    $words = ['Library', 'Close menu', 'Open menu', 'New folder', 'New tag', 'New bio', 'Switch light or dark theme'];
    foreach ($words as $word) {
        expect(trans($word, [], $lang))->not->toBe($word);
    }
    $folders = $this->actingAs($user)->get('/folders?lang='.$lang)->assertOk();
    $folders->assertSee('aria-label="'.e(trans('Open menu', [], $lang)).'"', false)->assertSee('aria-label="'.e(trans('Close menu', [], $lang)).'"', false)
        ->assertSee('<span class="hidden sm:inline">'.e(trans('New folder', [], $lang)).'</span>', false)->assertSee(trans('Library', [], $lang))
        ->assertSee('title="'.e(trans('Switch light or dark theme', [], $lang)).'"', false);
    $this->actingAs($user)->get('/tags?lang='.$lang)->assertSee('<span class="hidden sm:inline">'.e(trans('New tag', [], $lang)).'</span>', false);
})->with(['id', 'de', 'es', 'fr', 'ja', 'pt-BR', 'ru', 'zh-CN']);
