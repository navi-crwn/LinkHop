<?php

use App\Models\Link;
use App\Models\User;
use App\Support\LinkRouting;
use Hop\Auth\Models\ApiToken;
use Hop\Safety\Models\DomainBlacklist;

const TYPED = ['https://münchen.de/ä?ö=ü#ß', 'https://ja.wikipedia.org/wiki/日本'];
const SENT = ['https://xn--mnchen-3ya.de/%C3%A4?%C3%B6=%C3%BC#%C3%9F', 'https://ja.wikipedia.org/wiki/%E6%97%A5%E6%9C%AC'];

test('an address is written the way a browser sends it', function () {
    foreach (TYPED as $i => $url) {
        expect(LinkRouting::address($url))->toBe(SENT[$i])->and(LinkRouting::address(SENT[$i]))->toBe(SENT[$i])
            ->and(LinkRouting::address(' '.substr($url, 8)))->toBe(SENT[$i]);
    }
    expect(LinkRouting::address('https://me:pä@münchen.de:8443/ä'))->toBe('https://me:p%C3%A4@xn--mnchen-3ya.de:8443/%C3%A4')
        ->and(LinkRouting::address('https://example.com/a%20b?x=1&y=[2]'))->toBe('https://example.com/a%20b?x=1&y=[2]')
        ->and(LinkRouting::written('myapp://münchen/1'))->toBe('myapp://münchen/1')
        ->and(LinkRouting::written("https://example.com/\xff"))->toBe("https://example.com/\xff");
});

test('every form takes an address with letters of any language', function () {
    foreach (TYPED as $i => $url) {
        $this->post('/shorten', ['target_url' => $url])->assertSessionHasNoErrors();
        expect(Link::latest('id')->first()->target_url)->toBe(SENT[$i]);
    }
    $user = User::factory()->create();
    $this->actingAs($user)->post(route('links.store'), [
        'target_url' => TYPED[0], 'fallback_url' => TYPED[1], 'slug' => 'world', 'status' => 'active',
        'routing_rules' => [['device' => 'mobile', 'url' => TYPED[1]]],
        'app_links' => ['mode' => 'custom', 'ios' => TYPED[0]],
    ])->assertSessionHasNoErrors();
    $link = Link::where('slug', 'world')->sole();
    expect($link->target_url)->toBe(SENT[0])->and($link->fallback_url)->toBe(SENT[1])
        ->and($link->routing_rules[0]['url'])->toBe(SENT[1])->and($link->app_links['ios'])->toBe(SENT[0]);
    auth()->logout();
    $this->get('/l/world')->assertRedirect(SENT[0]);

    $key = ['Authorization' => 'Bearer '.ApiToken::generate($user->id, 'cli')['plain_token']];
    $this->withHeaders($key)->postJson('/api/shorten', ['url' => TYPED[1], 'alias' => 'by-api'])->assertSuccessful();
    expect(Link::where('slug', 'by-api')->sole()->target_url)->toBe(SENT[1]);
});

test('a blocked domain stays blocked in other letters', function () {
    DomainBlacklist::create(['domain' => 'evil-example.com', 'category' => 'malware']);
    DomainBlacklist::create(['domain' => 'xn--mnchen-3ya.de', 'category' => 'malware']);
    foreach (['https://ｅvil-example.com/', 'https://münchen.de/'] as $url) {
        $this->post('/shorten', ['target_url' => $url])->assertSessionHasErrors('target_url');
    }
});
