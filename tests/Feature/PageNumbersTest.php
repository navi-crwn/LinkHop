<?php

use App\Models\Link;
use App\Models\User;

// Many pages: the row of page numbers wraps, its arrows have names, and the numbers are written in the reader's language.
it('shows page numbers that wrap and that a screen reader can name', function () {
    $user = User::factory()->create();
    Link::insert(array_map(fn ($i) => ['user_id' => $user->id, 'slug' => "page-$i", 'target_url' => 'https://example.com', 'status' => 'active', 'created_at' => now(), 'updated_at' => now()], range(1, 260)));

    $page = $this->actingAs($user)->get('/links?page=2&lang=de')->assertOk();

    $page->assertSee('aria-label="Vorherige Seite"', false)->assertSee('aria-label="Nächste Seite"', false)
        ->assertSee('aria-current="page"', false)->assertDontSee('&amp;laquo;', false);
    expect($page->getContent())->toMatch('/<ul class="[^"]*flex-wrap[^"]*">\s*<li><a href="[^"]*" rel="prev"/');
});

// A focus outline may only be taken away where another one is drawn; the rule for all of them is at the end of app.css.
it('never takes the focus outline away without a replacement', function () {
    $css = file_get_contents(resource_path('css/app.css'));
    expect($css)->toContain(':focus-visible { outline: 2px solid var(--hop-focus); outline-offset: 2px; }');
    foreach (['app', 'qr', 'home', 'home-experience', 'link-hero', 'showcase'] as $file) {
        $rules = preg_grep('/outline:\s*(none|0)\b/', file(resource_path("css/$file.css")));
        $rules = array_filter($rules, fn ($line) => ! preg_match('/tabindex=\'-1\'|\.palette-head/', $line));
        expect(array_values($rules))->toBe([], "$file.css");
    }
});
