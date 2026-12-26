<?php

use App\Models\User;

/*
| One create form: the panel on My links. The old full page /links/create opens that panel, so the palette, bookmarks
| and the setup checklist all reach the form with every option (and the content warning).
*/

test('/links/create opens the create panel on My links', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->get('/links/create')->assertRedirect(route('links.index').'?create=1');
    $this->actingAs($user)->get('/links/create?create=qr')->assertRedirect(route('links.index').'?create=qr');
    $this->actingAs($user)->get('/links/create?create=<x>')->assertRedirect(route('links.index').'?create=1');
});

test('the panel holds the content warning and its reason, and the old page is gone', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->get(route('links.index'))->assertOk()
        ->assertSee('x-model="formData.content_warning"', false)
        ->assertSee('x-model="formData.warning_reason"', false);
    expect(view()->exists('link-create'))->toBeFalse();
});
