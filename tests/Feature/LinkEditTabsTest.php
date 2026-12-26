<?php

use App\Models\Link;
use App\Models\User;

/*
| The edit page groups its sections in five tabs inside one form: one Save sends every tab, the tab bar only appears
| when a script runs (the sections stack without one), and a refused save opens the tab with the problem.
*/

function tabsLink(User $user): Link
{
    return Link::create(['user_id' => $user->id, 'slug' => 'tabs'.fake()->unique()->numberBetween(1000, 99999), 'target_url' => 'https://example.com/a', 'status' => Link::STATUS_ACTIVE]);
}

/** The HTML of one tab panel, from its opening tag to the next panel (or the Save row). */
function tabPanel(string $html, string $id): string
{
    $start = strpos($html, 'data-tab-panel="'.$id.'"');
    expect($start)->not->toBeFalse("panel {$id}");
    $next = strpos($html, 'data-tab-panel="', $start + 20);
    $end = $next === false ? strpos($html, 'Save changes', $start) : $next;

    return substr($html, $start, $end - $start);
}

it('puts the sections in five tabs inside the one form, in order', function () {
    $user = User::factory()->create();
    $link = tabsLink($user);
    $html = $this->actingAs($user)->get(route('links.edit', $link))->assertOk()->getContent();

    expect(substr_count($html, 'role="tab"'))->toBe(5);
    preg_match_all('/data-tab-panel="([a-z]+)"/', $html, $m);
    expect($m[1])->toBe(['basics', 'protect', 'routing', 'social', 'note']);

    expect(tabPanel($html, 'basics'))->toContain('name="target_url"')->toContain('name="slug"')->toContain('name="folder_id"')->toContain('Organize');
    expect(tabPanel($html, 'protect'))->toContain('name="password"')->toContain('name="expires_at"')->toContain('name="max_clicks"')->toContain('name="fallback_url"');
    expect(tabPanel($html, 'routing'))->toContain(e(__('App store link')))->toContain(e(__('Routing and split')))->toContain(e(__('Open in the app')))->toContain(e(__('WhatsApp rotator')));
    expect(tabPanel($html, 'social'))->toContain('name="custom_title"')->toContain('name="content_warning"');
    expect(tabPanel($html, 'note'))->toContain('name="comment"');

    // One form, one Save button for every tab.
    $form = substr($html, strpos($html, 'action="'.route('links.update', $link).'"'));
    $form = substr($form, 0, strpos($form, '</form>'));
    expect($form)->toContain('data-tab-panel="basics"')->toContain('data-tab-panel="note"')
        ->and(substr_count($form, 'type="submit"'))->toBe(1);
});

it('keeps the sections visible without a script: only the tab bar waits for one', function () {
    $user = User::factory()->create();
    $html = $this->actingAs($user)->get(route('links.edit', tabsLink($user)))->getContent();

    expect($html)->toMatch('/<div x-cloak[^>]*role="tablist"/');
    // Panels are hidden by x-show only (a script), never by a class or the hidden attribute.
    preg_match_all('/<div id="tab-[a-z]+" data-tab-panel[^>]*>/', $html, $panels);
    expect($panels[0])->toHaveCount(5);
    foreach ($panels[0] as $tag) {
        expect($tag)->not->toContain('x-cloak')->not->toContain(' hidden')->not->toContain('class="hidden');
    }
});

it('marks the tab with the refused fields and counts them', function () {
    $user = User::factory()->create();
    $link = tabsLink($user);
    $this->actingAs($user)->from(route('links.edit', $link))
        ->put(route('links.update', $link), ['target_url' => $link->target_url, 'slug' => $link->slug, 'status' => 'active', 'max_clicks' => 0, 'fallback_url' => 'ftp://x'])
        ->assertSessionHasErrors(['max_clicks', 'fallback_url']);

    $html = $this->get(route('links.edit', $link))->getContent();
    preg_match('/formTabs\((.*?)\)" class/', $html, $m);
    expect(str_replace('\\u0022', '"', html_entity_decode($m[1])))->toContain('"protect":2')->toContain('"basics":0');
    preg_match('~<button[^>]*id="tab-btn-protect".*?</button>~s', $html, $tab);
    expect($tab[0])->toContain('bg-rose-600')->toContain('>2<');
    preg_match('~<button[^>]*id="tab-btn-basics".*?</button>~s', $html, $tab);
    expect($tab[0])->not->toContain('bg-rose-600');
});

it('has the tab names in every language', function () {
    foreach (['en', 'id', 'de', 'es', 'fr', 'ja', 'pt-BR', 'ru', 'zh-CN'] as $lang) {
        $d = json_decode(file_get_contents(base_path("lang/{$lang}.json")), true);
        foreach (['Basics', 'Protection and schedule', 'Routing', 'Social preview', 'Note', 'Parts of the link', 'Changed, not saved yet', 'Problems in this tab: :count'] as $key) {
            expect($d[$key] ?? '')->not->toBe('', "{$lang}: {$key}");
        }
    }
});
