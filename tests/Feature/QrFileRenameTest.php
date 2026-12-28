<?php

use App\Models\Link;
use App\Models\User;
use Illuminate\Support\Facades\Storage;

test('renaming a link takes its old QR picture away', function () {
    Storage::fake('public');
    $user = User::factory()->create(['email_verified_at' => now()]);
    $this->actingAs($user)->post(route('links.store'), ['target_url' => 'https://example.com', 'slug' => 'old-name', 'status' => 'active'])->assertSessionHasNoErrors();
    Storage::disk('public')->assertExists('qrcodes/old-name.png');
    $link = Link::sole();
    $form = ['target_url' => 'https://example.com', 'status' => 'active', 'content_warning' => 'none'];

    $this->actingAs($user)->put(route('links.update', $link), $form + ['slug' => 'new-name'])->assertSessionHasNoErrors();
    Storage::disk('public')->assertExists('qrcodes/new-name.png')->assertMissing('qrcodes/old-name.png');
    $this->actingAs($user)->put(route('links.update', $link), $form + ['slug' => 'new-name'])->assertSessionHasNoErrors();
    Storage::disk('public')->assertExists('qrcodes/new-name.png');
    $this->actingAs($user)->delete(route('links.destroy', $link));
    expect(Storage::disk('public')->allFiles())->toBe([]);
});
