<?php

use App\Models\Link;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/* Saving the edit form changes what the form shows and nothing else; a long picture address is saved or refused. */

beforeEach(function () {
    Storage::fake('public');
    Http::fake(['*' => Http::response('', 404)]);
    $this->user = User::factory()->create();
    $this->link = Link::create(['user_id' => $this->user->id, 'slug' => 'design1', 'target_url' => 'https://example.com/d', 'status' => 'active',
        'qr_fg_color' => '#123456', 'qr_bg_color' => '#fedcba', 'qr_logo_url' => 'https://example.com/logo.png']);
});

function saveEdit(array $extra = [])
{
    $link = test()->link->fresh();

    return test()->actingAs(test()->user)->put(route('links.update', $link), $extra + ['target_url' => $link->target_url, 'status' => 'active', 'slug' => $link->slug]);
}

test('saving the edit form keeps the QR colours and the logo', function () {
    saveEdit(['custom_title' => 'New title'])->assertSessionHasNoErrors();

    $link = $this->link->fresh();
    expect($link->custom_title)->toBe('New title')
        ->and([$link->qr_fg_color, $link->qr_bg_color, $link->qr_logo_url])->toBe(['#123456', '#fedcba', 'https://example.com/logo.png']);
});

test('QR values that are sent are still used, and a new link still starts black on white', function () {
    saveEdit(['qr_fg_color' => '#000001', 'qr_logo_url' => ''])->assertSessionHasNoErrors();
    expect([$this->link->fresh()->qr_fg_color, $this->link->fresh()->qr_bg_color, $this->link->fresh()->qr_logo_url])->toBe(['#000001', '#fedcba', null]);

    $this->actingAs($this->user)->post(route('links.store'), ['target_url' => 'https://example.com/new', 'slug' => 'brandnew', 'status' => 'active'])->assertSessionHasNoErrors();
    $new = Link::where('slug', 'brandnew')->sole();
    expect([$new->qr_fg_color, $new->qr_bg_color, $new->qr_logo_url])->toBe(['#000000', '#ffffff', null]);
});

test('a new slug redraws the QR picture with the same design and removes the old file', function () {
    Storage::disk('public')->put('qrcodes/design1.png', 'old');
    $this->link->forceFill(['qr_code_path' => 'qrcodes/design1.png'])->save();

    saveEdit(['slug' => 'design2'])->assertSessionHasNoErrors();

    expect($this->link->fresh()->qr_code_path)->toBe('qrcodes/design2.png')->and($this->link->fresh()->qr_fg_color)->toBe('#123456');
    Storage::disk('public')->assertExists('qrcodes/design2.png');
    Storage::disk('public')->assertMissing('qrcodes/design1.png');
});

test('the QR form on the link page keeps the logo unless it is asked to remove it', function () {
    $this->actingAs($this->user)->get(route('links.show', $this->link))->assertOk()->assertSee('Remove the logo');
    $colours = ['qr_fg_color' => '#222222', 'qr_bg_color' => '#ffffff'];

    $this->actingAs($this->user)->post(route('links.qr.update', $this->link), $colours)->assertSessionHasNoErrors();
    expect($this->link->fresh()->qr_logo_url)->toBe('https://example.com/logo.png');

    $this->actingAs($this->user)->post(route('links.qr.update', $this->link), $colours + ['remove_logo' => '1'])->assertSessionHasNoErrors();
    expect($this->link->fresh()->qr_logo_url)->toBeNull();
    $this->actingAs($this->user)->get(route('links.show', $this->link))->assertOk()->assertDontSee('Remove the logo');
});

test('a picture address of 500 characters is saved whole and a longer one is refused with a message', function () {
    $address = fn (int $length) => str_pad('https://example.com/', $length - 4, 'a').'.png';

    saveEdit(['custom_image_url' => $address(500), 'qr_logo_url' => $address(500)])->assertSessionHasNoErrors();
    expect($this->link->fresh()->custom_image_url)->toBe($address(500))->and($this->link->fresh()->qr_logo_url)->toBe($address(500));

    saveEdit(['custom_image_url' => $address(501)])->assertSessionHasErrors('custom_image_url');

    // SQLite takes any length, so the column itself is looked at where it has one
    if (DB::getDriverName() !== 'sqlite') {
        $lengths = collect(Schema::getColumns('links'))->whereIn('name', ['custom_image_url', 'qr_logo_url'])->pluck('type')->unique()->all();
        expect($lengths)->toBe(['varchar(500)']);
    }
});

test('the QR picture goes with the link however the link is deleted', function () {
    Storage::disk('public')->put('qrcodes/design1.png', 'x');
    $this->link->forceFill(['qr_code_path' => 'qrcodes/design1.png'])->save();

    $this->link->fresh()->delete();

    Storage::disk('public')->assertMissing('qrcodes/design1.png');
});
