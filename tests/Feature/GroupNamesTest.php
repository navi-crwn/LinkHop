<?php

use App\Models\Folder;
use App\Models\Tag;
use App\Models\User;

// Folder and tag names are unique per person. A failed rename reports on the page and leaves the
// "Create new folder" dialog closed (an error on "name" used to open it with the rejected name inside).

test('a second folder or tag with a name already in use is refused', function (string $kind) {
    $user = User::factory()->create();
    $model = $kind === 'folder' ? Folder::class : Tag::class;
    $model::create(['user_id' => $user->id, 'name' => 'Work']);

    $this->actingAs($user)->from(route($kind.'s.index'))->post(route($kind.'s.store'), ['name' => 'Work'])
        ->assertRedirect(route($kind.'s.index'))->assertSessionHasErrors('name');
    $this->actingAs($user)->postJson(route($kind.'s.store'), ['name' => 'Work'])->assertStatus(422);

    expect($model::where('user_id', $user->id)->where('name', 'Work')->count())->toBe(1);
})->with(['folder', 'tag']);

test('another person may use the same name', function (string $kind) {
    $model = $kind === 'folder' ? Folder::class : Tag::class;
    $model::create(['user_id' => User::factory()->create()->id, 'name' => 'Work']);
    $user = User::factory()->create();

    $this->actingAs($user)->post(route($kind.'s.store'), ['name' => 'Work'])->assertSessionHasNoErrors();
    expect($model::where('user_id', $user->id)->count())->toBe(1);
})->with(['folder', 'tag']);

test('renaming to a name in use is refused without opening the create dialog', function (string $kind) {
    $user = User::factory()->create();
    $model = $kind === 'folder' ? Folder::class : Tag::class;
    $model::create(['user_id' => $user->id, 'name' => 'Work']);
    $other = $model::create(['user_id' => $user->id, 'name' => 'Home']);

    $this->actingAs($user)->from(route($kind.'s.index'))->put(route($kind.'s.update', $other), ['name' => 'Work'])
        ->assertRedirect(route($kind.'s.index'))->assertSessionHasErrors($kind)->assertSessionDoesntHaveErrors('name');
    expect($other->fresh()->name)->toBe('Home');

    // keeping its own name is fine
    $this->actingAs($user)->put(route($kind.'s.update', $other), ['name' => 'Home'])->assertSessionHasNoErrors();
})->with(['folder', 'tag']);

test('the messages after creating or renaming follow the chosen language', function (string $kind) {
    $user = User::factory()->create();
    $this->actingAs($user)->withCookie('locale', 'id')->withHeader('Accept-Language', 'id')
        ->post(route($kind.'s.store'), ['name' => 'Kerja']);
    $model = $kind === 'folder' ? Folder::class : Tag::class;
    app()->setLocale('id');
    expect(__(ucfirst($kind).' added successfully.'))->not->toBe(ucfirst($kind).' added successfully.')
        ->and(__(ucfirst($kind).' updated successfully.'))->not->toBe(ucfirst($kind).' updated successfully.')
        ->and($model::where('user_id', $user->id)->count())->toBe(1);
})->with(['folder', 'tag']);
