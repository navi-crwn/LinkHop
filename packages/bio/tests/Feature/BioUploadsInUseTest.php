<?php

use App\Models\User;
use App\Services\UserDeletion;
use Hop\Bio\Models\BioLink;
use Hop\Bio\Models\BioPage;
use Hop\Bio\Support\BioUploads;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/*
| A picture that a page or block of any account still names stays on disk, however its name is written there. JSON
| columns write the slash as \/, which a search for the plain path does not find. Runs on SQLite and MariaDB.
*/

beforeEach(function () {
    Storage::fake('public');
    $this->mine = BioPage::create(['user_id' => User::factory()->create()->id, 'slug' => 'minepage', 'title' => 'M']);
    $this->other = BioPage::create(['user_id' => User::factory()->create()->id, 'slug' => 'otherpage', 'title' => 'O']);
});

function writtenAs(string $file): array
{
    return [
        'plain path' => $file,
        'stored address' => '/storage/'.$file,
        'full address with a query' => 'https://hel.ink/storage/'.$file.'?v=3#x',
        'encoded slash' => 'https://proxy.example.com/?u='.rawurlencode('https://hel.ink/storage/'.$file),
        'inside HTML' => '<p>Hi</p><img src="/storage/'.$file.'" alt="x">',
    ];
}

test('deleting an account keeps the pictures another account uses in its QR settings', function () {
    foreach (['qr-logos/shared.png', 'qr-logos/own.png', 'avatars/me.webp'] as $file) {
        Storage::disk('public')->put($file, 'x');
    }
    $this->mine->forceFill(['avatar_url' => 'avatars/me.webp', 'qr_settings' => ['image' => '/storage/qr-logos/own.png', 'logo_url' => 'qr-logos/shared.png']])->save();
    $this->other->forceFill(['qr_settings' => ['image' => '/storage/qr-logos/shared.png']])->save();
    expect(DB::table('bio_pages')->where('id', $this->other->id)->value('qr_settings'))->toContain('qr-logos\/shared.png');

    app(UserDeletion::class)->purgeById($this->mine->user_id, [], ['qr-logos/shared.png', '/storage/qr-logos/own.png']);

    Storage::disk('public')->assertExists('qr-logos/shared.png');
    Storage::disk('public')->assertMissing(['qr-logos/own.png', 'avatars/me.webp']);
});

test('a file counts as used in every form and place it can be named in, and goes once nothing names it', function (string $form) {
    $places = [
        fn ($v) => DB::table('bio_pages')->where('id', $this->other->id)->update(['background_value' => $v]),
        fn ($v) => $this->other->forceFill(['qr_settings' => ['image' => $v]])->save(),
        fn ($v) => DB::table('bio_pages')->where('id', $this->other->id)->update(['social_links' => json_encode([['platform' => 'web', 'value' => $v]])]),
        fn ($v) => BioLink::create(['bio_page_id' => $this->other->id, 'type' => 'text', 'title' => 'T', 'content' => $v, 'order' => 0, 'is_active' => true]),
    ];
    foreach ($places as $i => $put) {
        $file = "bio-images/aB3_x-{$i}.v2.png";
        Storage::disk('public')->put($file, 'x');
        $put(writtenAs($file)[$form]);
        BioUploads::deleteIfUnused('/storage/'.$file);
        Storage::disk('public')->assertExists($file);

        DB::table('bio_links')->delete();
        DB::table('bio_pages')->where('id', $this->other->id)->update(['background_value' => null, 'qr_settings' => null, 'social_links' => null]);
        BioUploads::deleteIfUnused('/storage/'.$file);
        Storage::disk('public')->assertMissing($file);
    }
})->with(array_keys(writtenAs('x/y')));

test('a version BioHop kept in the shared database counts too', function () {
    Schema::dropIfExists('bio_revisions');
    Schema::create('bio_revisions', function (Blueprint $table) {
        $table->id();
        $table->longText('snapshot');
    });
    Storage::disk('public')->put('avatars/old.webp', 'x');
    DB::table('bio_revisions')->insert(['snapshot' => json_encode(['page' => ['avatar_url' => 'avatars/old.webp']])]);

    BioUploads::deleteIfUnused('avatars/old.webp');
    Storage::disk('public')->assertExists('avatars/old.webp');
    Schema::drop('bio_revisions');
});
