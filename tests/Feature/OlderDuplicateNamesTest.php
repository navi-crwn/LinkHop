<?php

use App\Models\Folder;
use App\Models\Link;
use App\Models\Tag;
use App\Models\User;
use Hop\Auth\Models\ApiToken;
use Illuminate\Http\UploadedFile;

/*
| Folder and tag names became unique per person, but accounts may still hold two with one name from before. Both stay
| usable, and everything that names a folder or tag instead of picking it (the API, a CSV import) means the same one.
*/

function twins(User $user, string $model): array
{
    return [$model::create(['user_id' => $user->id, 'name' => 'Work']), $model::create(['user_id' => $user->id, 'name' => 'Work'])];
}

function importCsv($test, User $user, string $csv): void
{
    $location = $test->actingAs($user)->post('/links/import', ['file' => UploadedFile::fake()->createWithContent('links.csv', $csv)])->headers->get('Location');
    parse_str((string) parse_url($location, PHP_URL_QUERY), $query);
    $test->actingAs($user)->post('/links/import/confirm', ['token' => $query['preview']])->assertSessionHas('import_result');
}

test('one of two with the same name can be saved as it is and renamed, but no third one can be made', function (string $kind) {
    $model = $kind === 'folder' ? Folder::class : Tag::class;
    $user = User::factory()->create();
    [, $second] = twins($user, $model);

    $this->actingAs($user)->put(route($kind.'s.update', $second), ['name' => 'Work'])->assertSessionHasNoErrors();
    $this->actingAs($user)->post(route($kind.'s.store'), ['name' => 'Work'])->assertSessionHasErrors('name');
    $this->actingAs($user)->put(route($kind.'s.update', $second), ['name' => 'Work 2'])->assertSessionHasNoErrors();
    expect($model::where('user_id', $user->id)->orderBy('id')->pluck('name')->all())->toBe(['Work', 'Work 2']);
})->with(['folder', 'tag']);

test('a link can be moved to either of the two and edited there', function () {
    $user = User::factory()->create();
    [$first, $second] = twins($user, Folder::class);
    $link = Link::create(['user_id' => $user->id, 'slug' => 'moved', 'target_url' => 'https://example.com', 'status' => 'active', 'folder_id' => $first->id]);

    $this->actingAs($user)->postJson('/links/bulk', ['action' => 'move', 'ids' => [$link->id], 'folder_id' => $second->id])->assertOk();
    $this->actingAs($user)->put(route('links.update', $link), ['target_url' => 'https://example.com', 'slug' => 'moved', 'status' => 'active', 'folder_id' => $second->id])->assertSessionHasNoErrors();
    expect($link->fresh()->folder_id)->toBe($second->id);
});

test('the API and the CSV import put links in the same one, the oldest', function () {
    $user = User::factory()->create();
    [$first] = twins($user, Folder::class);
    [$tag] = twins($user, Tag::class);
    $token = ['Authorization' => 'Bearer '.ApiToken::generate($user->id, 'cli', 100, null, ['link:create'])['plain_token']];

    foreach (['Work', 'work'] as $i => $name) {
        $this->withHeaders($token)->postJson('/api/shorten', ['url' => 'https://example.com/api'.$i, 'folder' => $name])->assertCreated();
    }
    importCsv($this, $user, "destination,folder,tags\nhttps://example.com/csv1,Work,Work\nhttps://example.com/csv2,WORK,work\n");

    expect(Link::pluck('folder_id')->unique()->all())->toBe([$first->id])->and(Link::count())->toBe(4)
        ->and(Folder::count())->toBe(2)->and(Tag::count())->toBe(2)->and($tag->links()->count())->toBe(2);
});

test('an import without a folder uses the default folder, also when another folder has the same name', function () {
    $user = User::factory()->create();
    $default = Folder::create(['user_id' => $user->id, 'name' => 'Default', 'is_default' => true]);
    Folder::create(['user_id' => $user->id, 'name' => 'Default']);

    importCsv($this, $user, "destination\nhttps://example.com/csv\n");
    expect(Link::sole()->folder_id)->toBe($default->id);
});

test('a folder name the database cannot hold is refused by the API instead of ending in an error', function () {
    $token = ['Authorization' => 'Bearer '.ApiToken::generate(User::factory()->create()->id, 'cli', 100, null, ['link:create'])['plain_token']];
    $this->withHeaders($token)->postJson('/api/shorten', ['url' => 'https://example.com', 'folder' => str_repeat('a', 256)])
        ->assertStatus(422)->assertJsonStructure(['messages' => ['folder']]);
});

test('an older link that points at a short link can still be edited while its destination stays', function () {
    $user = User::factory()->create();
    $link = Link::create(['user_id' => $user->id, 'slug' => 'loop-a', 'target_url' => public_url('l/loop-b'), 'status' => 'active']);
    $form = ['target_url' => public_url('l/loop-b'), 'slug' => 'loop-a', 'status' => 'inactive'];

    $this->actingAs($user)->put(route('links.update', $link), $form)->assertSessionHasNoErrors();
    expect($link->fresh()->status)->toBe('inactive');
    $this->actingAs($user)->put(route('links.update', $link), ['target_url' => public_url('l/loop-c')] + $form)->assertSessionHasErrors('target_url');
});
