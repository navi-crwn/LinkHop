<?php

use App\Models\Folder;
use App\Models\Link;
use App\Models\LinkImportRun;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/*
| A CSV import makes every link once: a second click finds the first one working or done, and an import that was cut
| off goes on after the last row it finished. How far it got is in the database, so no cache store can lose it.
*/

/** Makes a preview for the CSV and returns its token. */
function importToken($test, User $user, string $csv): string
{
    $location = $test->actingAs($user)->post('/links/import', ['file' => UploadedFile::fake()->createWithContent('links.csv', $csv)])->headers->get('Location');
    parse_str((string) parse_url($location, PHP_URL_QUERY), $query);

    return $query['preview'];
}

function importRows(int $n): string
{
    return "destination\n".collect(range(1, $n))->map(fn ($i) => "https://example.com/row-{$i}")->implode("\n");
}

/** Throws while the nth link is being saved, once. */
function cutImportAt(int $n): void
{
    $made = 0;
    Link::creating(function () use (&$made, $n) {
        if (++$made === $n) {
            throw new RuntimeException('cut off');
        }
    });
}

test('an import that is cut off says how far it got, and sent again it does only the rest', function () {
    $user = User::factory()->create();
    $token = importToken($this, $user, importRows(6));
    cutImportAt(4);
    $this->actingAs($user)->post('/links/import/confirm', ['token' => $token])->assertServerError();
    expect(Link::where('user_id', $user->id)->count())->toBe(3);

    $this->actingAs($user)->get(route('links.import', ['preview' => $token]))->assertOk()
        ->assertSee('The import stopped before the end')->assertSee('Rows done: 3 of 6. Links created: 3.')->assertSee('Continue');

    $this->actingAs($user)->followingRedirects()->post('/links/import/confirm', ['token' => $token])->assertSee('6 links were created.');
    expect(Link::where('user_id', $user->id)->pluck('target_url')->countBy()->max())->toBe(1)
        ->and(Link::where('user_id', $user->id)->count())->toBe(6);
});

test('a second confirm while the first is still running makes nothing and says so', function () {
    $user = User::factory()->create();
    $token = importToken($this, $user, importRows(5));
    $second = null;
    Link::created(function () use (&$second, $user, $token) {
        $second ??= $this->actingAs($user)->followingRedirects()->post('/links/import/confirm', ['token' => $token]);
    });
    $this->actingAs($user)->post('/links/import/confirm', ['token' => $token]);
    $second->assertOk()->assertSee('This import is still running');
    expect(Link::where('user_id', $user->id)->count())->toBe(5)->and(LinkImportRun::sole()->created)->toBe(5);
});

test('it does not depend on the cache store: the file store is as safe', function () {
    config(['cache.default' => 'file', 'cache.stores.file.path' => $path = sys_get_temp_dir().'/la6-cache-'.uniqid()]);
    $user = User::factory()->create();
    $token = importToken($this, $user, importRows(3));
    $nested = false;
    Link::created(function () use (&$nested, $user, $token) {
        if (! $nested) {
            $nested = true;
            $this->actingAs($user)->post('/links/import/confirm', ['token' => $token]);
        }
    });
    $this->actingAs($user)->post('/links/import/confirm', ['token' => $token]);
    expect(Link::where('user_id', $user->id)->count())->toBe(3);
    Cache::store('file')->flush();
    @rmdir($path);
});

test('a request that lost the import to another one undoes its row and stops', function () {
    $user = User::factory()->create();
    $token = importToken($this, $user, importRows(4));
    $made = 0;
    Link::created(function () use (&$made) {
        if (++$made === 2) {
            // what another request does after the first one said nothing for a minute
            DB::table('link_import_runs')->update(['worker' => 'another']);
        }
    });
    $this->actingAs($user)->post('/links/import/confirm', ['token' => $token]);
    expect(LinkImportRun::sole()->finished_at)->toBeNull();
    // the row in work was undone, with it the takeover this test wrote inside the same transaction
    expect(Link::where('user_id', $user->id)->count())->toBe(LinkImportRun::sole()->created);
});

test('a long import stops by itself in time and offers to go on', function () {
    $user = User::factory()->create();
    $token = importToken($this, $user, importRows(5));
    $made = 0;
    Link::created(function () use (&$made) {
        if (++$made === 2) {
            $this->travel(50)->seconds();
        }
    });
    $this->actingAs($user)->followingRedirects()->post('/links/import/confirm', ['token' => $token])
        ->assertSee('Rows done: 2 of 5. Links created: 2.');
    $this->actingAs($user)->followingRedirects()->post('/links/import/confirm', ['token' => $token])->assertSee('5 links were created.');
    expect(Link::where('user_id', $user->id)->count())->toBe(5);
});

test('when the checked rows are gone the page still says what was done, and the file marks those as duplicates', function () {
    $user = User::factory()->create();
    $token = importToken($this, $user, importRows(4));
    cutImportAt(3);
    $this->actingAs($user)->post('/links/import/confirm', ['token' => $token]);
    Cache::forget('linkimport:'.$user->id.':'.$token);
    $this->actingAs($user)->followingRedirects()->post('/links/import/confirm', ['token' => $token])
        ->assertSee('It got to row 3 of the file. Links created: 2.');

    $again = importToken($this, $user, importRows(4));
    expect(collect(Cache::get('linkimport:'.$user->id.':'.$again))->pluck('status')->all())->toBe(['duplicate', 'duplicate', 'ok', 'ok']);
});

test('the same file checked in two tabs and confirmed in both makes the links once', function () {
    $user = User::factory()->create();
    [$one, $two] = [importToken($this, $user, importRows(3)), importToken($this, $user, importRows(3))];
    $this->actingAs($user)->post('/links/import/confirm', ['token' => $one]);
    $this->actingAs($user)->post('/links/import/confirm', ['token' => $two]);
    expect(Link::where('user_id', $user->id)->count())->toBe(3);
});

test('a continued import keeps to the allowance and the choice about duplicates', function () {
    config(['limits.user.max_links_per_day' => 5]);
    $user = User::factory()->create();
    $token = importToken($this, $user, importRows(2)."\nhttps://example.com/row-1\nhttps://example.com/row-3\nhttps://example.com/row-4\nhttps://example.com/row-5");
    cutImportAt(2);
    $this->actingAs($user)->post('/links/import/confirm', ['token' => $token, 'allow_duplicates' => '1']);
    $this->actingAs($user)->followingRedirects()->post('/links/import/confirm', ['token' => $token])
        ->assertSee('5 links were created.')->assertSee('Skipped: your link allowance is used up.');
    expect(Link::where('user_id', $user->id)->where('target_url', 'https://example.com/row-1')->count())->toBe(2)
        ->and(Link::where('user_id', $user->id)->count())->toBe(5);
});

test('an import does not pass the caps for folders and tags, and names that exist still work', function () {
    config(['limits.user.max_folders' => 1, 'limits.user.max_tags' => 1]);
    $user = User::factory()->create();
    Folder::create(['user_id' => $user->id, 'name' => 'Work']);
    Tag::create(['user_id' => $user->id, 'name' => 'red']);
    $token = importToken($this, $user, "destination,folder,tags\nhttps://example.com/1,work,RED\nhttps://example.com/2,New,\nhttps://example.com/3,,blue\nhttps://example.com/4,,");
    $this->actingAs($user)->followingRedirects()->post('/links/import/confirm', ['token' => $token])
        ->assertSee('2 links were created.')->assertSee('Skipped: your account has no room for another folder.')->assertSee('Skipped: your account has no room for another tag.');
    expect(Folder::count())->toBe(1)->and(Tag::count())->toBe(1);
});

test('the button is off while the import runs', function () {
    $user = User::factory()->create();
    $token = importToken($this, $user, importRows(2));
    $this->actingAs($user)->get(route('links.import', ['preview' => $token]))
        ->assertSee('x-on:submit="submitting = true"', false)->assertSee(':disabled="submitting ||', false)->assertSee('x-on:pageshow.window="submitting = false"', false);
});

test('the progress of an import is private and goes away after a day', function () {
    [$alice, $bob] = [User::factory()->create(), User::factory()->create()];
    $token = importToken($this, $alice, importRows(2));
    $this->actingAs($alice)->post('/links/import/confirm', ['token' => $token]);
    $this->actingAs($bob)->get(route('links.import', ['preview' => $token]))->assertRedirect(route('links.import'));
    $this->artisan('idempotency:prune');
    expect(LinkImportRun::count())->toBe(1);
    $this->travel(25)->hours();
    $this->artisan('idempotency:prune');
    expect(LinkImportRun::count())->toBe(0);
});
