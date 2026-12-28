<?php

use App\Models\Link;
use App\Models\LinkClick;
use App\Models\User;
use App\Support\ClickInsights;
use App\Support\ClickSource;
use Illuminate\Support\Facades\DB;

/*
| The numbers on /analytics and on the page of one link add up: the chart has every click of the period, the lists of
| browsers and systems come from all of them, and a percentage is a share of all clicks and not of the rows shown.
*/

function clicksOn(Link $link, int $many, array $extra = []): void
{
    $rows = array_fill(0, $many, $extra + ['link_id' => $link->id, 'user_agent' => null, 'clicked_at' => now()->subHour()]);
    foreach (array_chunk($rows, 500) as $chunk) {
        LinkClick::insert($chunk);
    }
}

function numbersLink(User $user, string $slug = 'numbers'): Link
{
    return Link::create(['user_id' => $user->id, 'slug' => $slug, 'target_url' => "https://{$slug}.example.com/p", 'status' => 'active']);
}

test('the chart of a few days has every click, each hour of each day apart', function () {
    $this->travelTo('2027-03-04 10:30:00');
    $user = User::factory()->create();
    $link = numbersLink($user);
    foreach (['2027-03-01 09:10', '2027-03-02 09:20', '2027-03-02 09:50', '2027-03-03 09:30'] as $at) {
        clicksOn($link, 1, ['clicked_at' => $at]);
    }
    $page = $this->actingAs($user)->get('/analytics?range=custom&from=2027-03-01&to=2027-03-03')->assertOk();
    $points = $page->viewData('timeline');
    expect($points)->toHaveCount(72)->and($points->pluck('label')->unique())->toHaveCount(72)
        ->and($points->where('total', '>', 0)->all())->toBe([
            9 => ['label' => 'Mar 1, 09:00', 'total' => 1], 33 => ['label' => 'Mar 2, 09:00', 'total' => 2], 57 => ['label' => 'Mar 3, 09:00', 'total' => 1],
        ]);

    // 24 hours reach over 25 clock hours: the first and the last have the same name and are still two points
    clicksOn($link, 2, ['clicked_at' => '2027-03-03 10:45']);
    clicksOn($link, 3, ['clicked_at' => '2027-03-04 10:15']);
    $day = $this->actingAs($user)->get('/analytics?range=24h')->assertOk();
    expect($day->viewData('timeline')->pluck('total')->all())->toBe([2, ...array_fill(0, 23, 0), 3])->and($day->viewData('totalClicks'))->toBe(5);
});

test('the page of one link has every day, also those without clicks', function () {
    $this->travelTo('2027-03-04 10:30:00');
    $user = User::factory()->create();
    clicksOn($link = numbersLink($user), 2, ['clicked_at' => '2027-03-01 09:10']);
    $days = $this->actingAs($user)->get(route('links.show', $link))->assertOk()->viewData('dailyClicks');
    expect($days)->toHaveCount(31)->and(array_filter($days))->toBe(['Mar 1' => 2]);
});

test('browsers and systems count every click', function () {
    $user = User::factory()->create();
    $link = numbersLink($user);
    clicksOn($link, 1200, ['user_agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/126.0.0.0 Safari/537.36']);
    clicksOn($link, 300, ['user_agent' => 'Mozilla/5.0 (X11; Linux x86_64; rv:130.0) Gecko/20100101 Firefox/130.0']);
    clicksOn($link, 5, ['user_agent' => '12345']);
    foreach (['read', 'from the cache'] as $time) {
        $page = $this->actingAs($user)->get('/analytics')->assertOk();
        expect(array_slice($page->viewData('browserStats'), 0, 2, true))->toBe(['Chrome' => 1200, 'Firefox' => 300], $time)
            ->and(array_slice($page->viewData('osStats'), 0, 2, true))->toBe(['Windows' => 1200, 'GNU/Linux' => 300], $time);
    }
});

test('the browser, system and domain lists add up, however many different visitors there are', function () {
    $user = User::factory()->create();
    $link = numbersLink($user);
    $rows = [];
    foreach (range(1, 2100) as $i) {
        $rows[] = ['link_id' => $link->id, 'clicked_at' => now()->subHour(), 'referer' => "https://blog.example/post-{$i}",
            'user_agent' => $i % 2 ? "Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/126.0.{$i}.0 Safari/537.36" : "Mozilla/5.0 (X11; Linux x86_64; rv:130.0) Gecko/{$i} Firefox/130.0"];
    }
    foreach (array_chunk($rows, 500) as $chunk) {
        LinkClick::insert($chunk);
    }
    clicksOn($link, 40, ['referer' => 'https://other.example/']);   // no user agent at all
    $page = $this->actingAs($user)->get('/analytics?lang=de')->assertOk()->assertSee('title="Andere"', false);
    foreach (['browserStats', 'osStats'] as $list) {
        expect(array_sum($page->viewData($list)))->toBe(2140)
            ->and($page->viewData($list)['Unknown'])->toBe(40)
            ->and($page->viewData($list)['Other'])->toBe(1101);   // 1,000 strings are told apart, the empty one included
    }
    expect($page->viewData('domains'))->toBe(['blog.example' => 2100, 'other.example' => 40])
        ->and($page->viewData('referers'))->toHaveCount(10);
});

test('percentages are shares of all clicks', function () {
    $user = User::factory()->create();
    foreach (range(1, 7) as $i) {
        clicksOn($link = numbersLink($user, "share{$i}"), 100, ['country' => ['ID', 'DE', 'US', 'FR', 'JP', 'BR', 'RU'][$i - 1], 'referer' => "https://ref.example/{$i}"]);
    }
    clicksOn($link, 1, ['country' => 'ZA', 'in_app' => 'Instagram']);
    $html = $this->actingAs($user)->get('/analytics')->assertOk()->getContent();
    $list = fn (string $html, string $label) => preg_match('#title="'.preg_quote($label, '#').'".*?>((?:&lt;)?\d+%)</span>#s', $html, $m) ? html_entity_decode($m[1]) : null;
    expect($list($html, '/share1'))->toBe('14%')
        ->and($list($html, 'Indonesia'))->toBe('14%')
        ->and($list($html, 'share2.example.com'))->toBe('14%')
        ->and($list($html, 'ref.example'))->toBe('100%')     // all of its seven addresses, not the five most used
        ->and($list($html, 'https://ref.example/3'))->toBe('14%')
        ->and($list($html, 'Instagram'))->toBe('<1%');

    // the page of one link: 1 of 101 clicks came from inside an app
    expect($list($this->actingAs($user)->get(route('links.show', $link))->assertOk()->getContent(), 'Instagram'))->toBe('1%');
});

test('one pass gives the same numbers as counting each', function () {
    $user = User::factory()->create();
    $link = numbersLink($user);
    clicksOn($link, 4, ['source' => ClickSource::DIRECT, 'visitor_hash' => 'a', 'country' => 'ID', 'user_agent' => 'X Mobile', 'is_proxy' => true]);
    clicksOn($link, 3, ['source' => ClickSource::QR, 'visitor_hash' => 'b', 'country' => 'DE', 'in_app' => 'Instagram']);
    clicksOn($link, 2, ['source' => 'nfc', 'visitor_hash' => null]);
    expect(ClickInsights::summarize(LinkClick::where('link_id', $link->id)))->toBe([
        'total' => 9, 'mobile' => 4, 'proxy' => 4, 'countries' => 3, 'unique' => 2,
        'sources' => ['direct' => 4, 'qr' => 3, 'other' => 2], 'in_app' => ['Instagram' => 3], 'in_app_total' => 3,
    ])->and(ClickInsights::summarize(LinkClick::where('link_id', 0))['total'])->toBe(0);
});

test('the pages go over the clicks a fixed, small number of times', function () {
    $user = User::factory()->create();
    foreach (range(1, 12) as $i) {
        clicksOn(numbersLink($user, "scan{$i}"), 2, ['user_agent' => 'Mozilla/5.0 (X11; Linux x86_64; rv:130.0) Gecko/20100101 Firefox/130.0', 'country' => 'ID']);
    }
    $scans = 0;
    DB::listen(function ($query) use (&$scans) {
        $scans += preg_match('/from ["`]link_clicks/', $query->sql);
    });
    $this->actingAs($user)->get('/analytics')->assertOk();
    expect($scans)->toBeLessThanOrEqual(13);
});
