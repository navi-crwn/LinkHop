<?php

use App\Models\HopApp;
use App\Models\User;
use App\Providers\AppServiceProvider;
use App\Support\FamilyApps;
use Hop\Ui\Apps;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;

/** An install on somebody's own server, with the apps that were added to its hub. */
function ownServer(array $installed = []): void
{
    config(['app.url' => 'https://link.example.test', 'hop.hub_url' => 'https://hub.example.test', 'hop-auth.hub_url' => 'https://hub.example.test', 'hop.public_url' => 'https://example.test']);
    foreach ($installed as $slug => $extra) {
        HopApp::create(['slug' => $slug, 'name' => ucfirst($slug), 'url' => "https://$slug.example.test", 'secret' => str_repeat('s', 40), ...$extra]);
    }
    FamilyApps::forget();
}
afterEach(fn () => FamilyApps::forget());

it('lists the apps that are installed next to it, whatever .env says', function () {
    ownServer(['notehop' => [], 'filehop' => [], 'payhop' => ['status' => 'off'], 'imperium' => ['hidden' => true]]);
    config(['hop.apps.biohop.url' => 'https://bio.hel.ink']);

    $page = $this->actingAs(User::factory()->create())->get('/dashboard')->assertOk();

    $page->assertSee('https://notehop.example.test/auth/sso')->assertSee('https://filehop.example.test/auth/sso')
        ->assertDontSee('payhop.example.test')->assertDontSee('imperium.example.test')->assertDontSee('https://bio.hel.ink');
    expect(collect(Apps::all())->pluck('slug')->all())->toBe(['hub', 'notehop', 'filehop'])
        ->and(config('hop.control_url'))->toBe('https://imperium.example.test');
});

it('leaves an app out when .env says so, also when it is installed', function () {
    ownServer(['notehop' => [], 'biohop' => [], 'imperium' => ['hidden' => true]]);
    config(['hop.apps.biohop.enabled' => false]);

    $this->actingAs(User::factory()->create())->get('/dashboard')->assertOk()
        ->assertSee('https://notehop.example.test/auth/sso')->assertDontSee('biohop.example.test');
    expect(collect(Apps::all())->pluck('slug')->all())->toBe(['hub', 'notehop'])
        ->and(collect(Apps::family())->pluck('slug')->all())->not->toContain('biohop');
});

it('lets an own address in .env go before the registry, and shows nothing that is not installed', function () {
    ownServer(['notehop' => []]);
    config(['hop.apps.notehop.url' => 'https://notes.example.test']);
    FamilyApps::load();
    expect(collect(Apps::all())->pluck('url', 'slug')->all())->toBe(['hub' => 'https://hub.example.test', 'notehop' => 'https://notes.example.test']);
});

it('asks nothing extra for a visitor of a short link, and nothing on hel.ink', function () {
    ownServer(['notehop' => []]);
    $this->get('/l/not-there');
    expect(config('hop.apps.notehop.url'))->toBe('https://note.hel.ink');

    config(['hop.hub_url' => 'https://hub.hel.ink']);
    $this->get('/about')->assertOk();
    expect(config('hop.apps.notehop.url'))->toBe('https://note.hel.ink');
});

it('asks the browser for https only when the site has it', function () {
    config(['app.url' => 'http://192.168.1.20:8000']);
    expect($this->get('/about')->headers->get('Content-Security-Policy'))->not->toContain('upgrade-insecure-requests');
    config(['app.url' => 'https://link.example.test']);
    expect($this->get('/about')->headers->get('Content-Security-Policy'))->toContain('upgrade-insecure-requests');
});

it('shows this install\'s own support address, in every language', function (string $lang) {
    config(['mail.addresses.support' => 'help@example.test']);
    foreach (['/contact', '/terms', '/privacy', '/l/not-there'] as $path) {
        $this->get("$path?lang=$lang")->assertSee('mailto:help@example.test', false)->assertDontSee('support@hel.ink');
    }
    $this->actingAs(User::factory()->create())->get("/api-docs?lang=$lang")->assertSee('mailto:help@example.test', false)->assertDontSee('support@hel.ink');
})->with(['en', 'id', 'de', 'es', 'fr', 'ja', 'pt-BR', 'ru', 'zh-CN']);

it('writes to hel.ink only from hel.ink', function () {
    $mail = function (array $env): array {
        $code = 'foreach (json_decode($argv[1], true) as $k => $v) { putenv("$k=$v"); $_ENV[$k] = $_SERVER[$k] = $v; } require $argv[2]."/vendor/autoload.php"; echo json_encode((require $argv[2]."/config/mail.php")["addresses"] + ["backup" => (function () use ($argv) { return default_mailbox("admin"); })()]);';
        exec(implode(' ', array_map('escapeshellarg', [PHP_BINARY, '-r', $code, '--', json_encode($env), base_path()])), $out);

        return json_decode(implode('', $out), true);
    };
    $none = ['ADMIN_EMAIL' => '', 'SUPPORT_EMAIL' => '', 'SECURITY_EMAIL' => '', 'FEEDBACK_EMAIL' => ''];

    expect($mail([...$none, 'APP_URL' => 'https://link.hel.ink', 'SUPERADMIN_EMAIL' => 'me@example.test']))
        ->toBe(['admin' => 'admin@hel.ink', 'support' => 'support@hel.ink', 'security' => 'security@hel.ink', 'feedback' => 'feedback@hel.ink', 'backup' => 'admin@hel.ink'])
        ->and($mail([...$none, 'APP_URL' => 'https://link.example.test', 'SUPERADMIN_EMAIL' => 'me@example.test', 'MAIL_FROM_ADDRESS' => 'links@example.test']))
        ->toBe(['admin' => 'me@example.test', 'support' => 'links@example.test', 'security' => 'me@example.test', 'feedback' => 'me@example.test', 'backup' => 'me@example.test']);
});

it('names every setting in .env.example that the README and the changelog point to', function () {
    $example = file_get_contents(base_path('.env.example'));
    foreach (['HOP_TRUSTED_HOSTS', 'DB_QUEUE', 'LIMIT_USER_PER_DAY', 'LIMIT_USER_ACTIVE', 'LIMIT_USER_FOLDERS', 'LIMIT_USER_TAGS', 'LIMIT_LINK_COMMENTS', 'LINK_RESCAN_PER_RUN', 'LINK_RESCAN_SECONDS', 'SUPPORT_EMAIL', 'ADMIN_EMAIL', 'MAIL_SCHEME', 'NOTEHOP_URL', 'FILEHOP_URL', 'PAYHOP_URL'] as $key) {
        expect($example)->toMatch("/^(# )?$key=/m");
    }
    expect($example)->not->toContain('MAIL_ENCRYPTION');
    foreach (glob(base_path('README*.md')) as $readme) {
        expect(file_get_contents($readme))->toContain('schedule:work');
    }
});

test('an install in production on a plain http address keeps its links on http', function () {
    $scheme = function (string $address) {
        config(['app.env' => 'production', 'app.url' => $address]);
        URL::forceScheme(null);
        URL::setRequest(Request::create($address));
        (new AppServiceProvider(app()))->boot();

        return parse_url(url('/about'), PHP_URL_SCHEME);
    };
    expect($scheme('http://192.168.1.20:8010'))->toBe('http')->and($scheme('https://links.example.test'))->toBe('https');
    URL::forceScheme(null);
});
