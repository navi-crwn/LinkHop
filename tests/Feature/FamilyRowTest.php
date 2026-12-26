<?php

use Illuminate\Support\Facades\Blade;

/** "Part of HEL.ink": the brand, a link to this family's hub, and a HOP ID mark that always has a picture. */
test('on a self-hosted family the row names HEL.ink, links to the hub and uses the local mark', function () {
    config(['hop.hub_url' => 'https://id.example.org']);
    $html = Blade::render("@include('partials.family-row')");

    expect($html)->toContain('<b>HEL.ink</b>')->not->toContain('Hop Easy Link')
        ->toContain('href="https://id.example.org"')
        ->toContain('src="'.asset('images/brand/rabbit-mark.png').'"');
    expect(preg_match('#<img src="([^"]+)"#', $html, $m))->toBe(1)->and($m[1])->not->toBe('');
    expect(file_exists(public_path('images/brand/rabbit-mark.png')))->toBeTrue();
});

test('on the public family the row links to hel.ink and uses the manifest mark', function () {
    config(['hop.hub_url' => 'https://hub.hel.ink']);
    $html = Blade::render("@include('partials.family-row')");

    expect($html)->toContain('href="https://hel.ink"')
        ->toMatch('#<img src="https://hel\.ink/hop-assets/[^"]+"#');
});
