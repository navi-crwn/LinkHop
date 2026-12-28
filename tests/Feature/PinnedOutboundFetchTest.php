<?php

use App\Models\User;
use App\Services\LinkService;
use App\Services\PinnedFetch;
use App\Support\QrPng;
use Hop\Safety\UrlGuard;

/** A guard that resolves from a fixed table. `$allowLoopback` lets the table point at 127.0.0.1 for the local test server. */
function tableGuard(array $answers, bool $allowLoopback = false): UrlGuard
{
    return new class($answers, $allowLoopback) extends UrlGuard
    {
        public function __construct(private array $answers, private bool $allowLoopback) {}

        protected function resolveHost(string $host): array
        {
            return $this->answers[$host] ?? [];
        }

        protected function isPublicIp(string $ip): bool
        {
            return ($this->allowLoopback && $ip === '127.0.0.1') || parent::isPublicIp($ip);
        }
    };
}

/** @return array{0: int, 1: resource, 2: string} port, process, router file */
function startPageServer(string $body): array
{
    $probe = stream_socket_server('tcp://127.0.0.1:0');
    $port = (int) substr(strrchr((string) stream_socket_get_name($probe, false), ':'), 1);
    fclose($probe);
    $router = tempnam(sys_get_temp_dir(), 'router').'.php';
    file_put_contents($router, '<?php echo '.var_export($body, true).';');
    $process = proc_open([PHP_BINARY, '-S', '127.0.0.1:'.$port, $router], [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes);
    for ($i = 0; $i < 50; $i++) {
        if (@fsockopen('127.0.0.1', $port)) {
            break;
        }
        usleep(100000);
    }

    return [$port, $process, $router];
}

function stopPageServer(array $server): void
{
    proc_terminate($server[1]);
    proc_close($server[1]);
    @unlink($server[2]);
}

const PAGE = '<html><head><title>Pinned title</title><meta property="og:title" content="Pinned OG"></head><body></body></html>';

test('the Open Graph lookup connects to the address that was checked, not to a second DNS answer', function () {
    $server = startPageServer(PAGE);
    try {
        // site.example does not exist in DNS: the page can only be reached through the pinned address
        app()->instance(UrlGuard::class, tableGuard(['site.example' => ['127.0.0.1']], allowLoopback: true));
        $this->actingAs(User::factory()->create())
            ->postJson('/links/fetch-og', ['url' => 'http://site.example:'.$server[0].'/page'])
            ->assertOk()
            ->assertJsonPath('data.title', 'Pinned OG');
    } finally {
        stopPageServer($server);
    }
});

test('the title lookup connects to the address that was checked, not to a second DNS answer', function () {
    $server = startPageServer(PAGE);
    try {
        app()->instance(UrlGuard::class, tableGuard(['site.example' => ['127.0.0.1']], allowLoopback: true));
        $this->actingAs(User::factory()->create())
            ->postJson('/api/utils/fetch-title', ['url' => 'http://site.example:'.$server[0].'/page'])
            ->assertOk()
            ->assertJsonPath('title', 'Pinned title');
    } finally {
        stopPageServer($server);
    }
});

test('the Open Graph and title lookups still refuse an internal address', function () {
    $user = User::factory()->create();
    $this->actingAs($user)->postJson('/links/fetch-og', ['url' => 'http://127.0.0.1/admin'])->assertStatus(422);
    $this->actingAs($user)->postJson('/api/utils/fetch-title', ['url' => 'http://127.0.0.1/admin'])->assertStatus(422);
});

test('the QR logo fetch connects to the address that was checked, not to a second DNS answer', function () {
    $image = imagecreatetruecolor(40, 40);
    imagefilledrectangle($image, 0, 0, 40, 40, imagecolorallocate($image, 255, 0, 0));
    ob_start();
    imagepng($image);
    $server = startPageServer((string) ob_get_clean());
    try {
        // logo.example does not exist in DNS: the logo can only be reached through the pinned address
        app()->instance(UrlGuard::class, tableGuard(['logo.example' => ['127.0.0.1']], allowLoopback: true));
        $qr = QrPng::render('https://example.com', 512);

        $out = app(LinkService::class)->overlayLogo($qr, 'http://logo.example:'.$server[0].'/logo.png');

        expect($out)->not->toBe($qr);
        $drawn = imagecreatefromstring($out);
        imagepalettetotruecolor($drawn); // see QrLogoOverlayTest
        expect(imagecolorat($drawn, 256, 256) & 0xFFFFFF)->toBe(0xFF0000);
    } finally {
        stopPageServer($server);
    }
});

test('a QR logo that is larger than the limit is cut off on the wire and left out', function () {
    $server = startPageServer(str_repeat('x', QrPng::MAX_LOGO_BYTES * 4));
    try {
        app()->instance(UrlGuard::class, tableGuard(['logo.example' => ['127.0.0.1']], allowLoopback: true));
        $qr = QrPng::render('https://example.com', 512);

        expect(app(LinkService::class)->overlayLogo($qr, 'http://logo.example:'.$server[0].'/huge.png'))->toBe($qr);
    } finally {
        stopPageServer($server);
    }
});

test('the title and preview lookups read the start of a large page and no more', function () {
    $server = startPageServer(PAGE.str_repeat('x', 3 * 1024 * 1024));
    try {
        app()->instance(UrlGuard::class, tableGuard(['site.example' => ['127.0.0.1']], allowLoopback: true));
        $url = 'http://site.example:'.$server[0].'/page';
        expect(strlen(PinnedFetch::page($url, 5, 'test')))->toBe(PinnedFetch::MAX_PAGE_BYTES);
        $user = User::factory()->create();
        $this->actingAs($user)->postJson('/links/fetch-og', ['url' => $url])->assertOk()->assertJsonPath('data.title', 'Pinned OG');
        $this->actingAs($user)->postJson('/api/utils/fetch-title', ['url' => $url])->assertOk()->assertJsonPath('title', 'Pinned title');
    } finally {
        stopPageServer($server);
    }
});

test('a page that answers with an error or a redirect gives no title', function () {
    foreach (['http_response_code(404);' => PAGE, 'header("Location: /other"); if ($_SERVER["REQUEST_URI"] === "/page") exit;' => PAGE] as $head => $body) {
        $server = startPageServer(PAGE);
        file_put_contents($server[2], '<?php '.$head.' echo '.var_export($body, true).';');
        try {
            app()->instance(UrlGuard::class, tableGuard(['site.example' => ['127.0.0.1']], allowLoopback: true));
            $this->actingAs(User::factory()->create())->postJson('/api/utils/fetch-title', ['url' => 'http://site.example:'.$server[0].'/page'])
                ->assertOk()->assertJsonPath('title', null);
        } finally {
            stopPageServer($server);
        }
    }
});

test('an account can ask for a title or a preview 30 times a minute', function (string $path) {
    $user = User::factory()->create();
    foreach (range(1, 30) as $i) {
        $this->actingAs($user)->postJson($path, ['url' => 'http://127.0.0.1/x'])->assertStatus(422);
    }
    $this->actingAs($user)->postJson($path, ['url' => 'http://127.0.0.1/x'])->assertStatus(429);
})->with(['/links/fetch-og', '/api/utils/fetch-title']);

test('a host that answers with an address inside a private network is not fetched', function (string $ip) {
    app()->instance(UrlGuard::class, tableGuard(['inside.example' => ['93.184.216.34', $ip]]));

    expect(fn () => PinnedFetch::curl('https://inside.example/'))->toThrow(RuntimeException::class);
})->with(['10.0.0.7', '100.64.0.7', '198.18.0.7', '192.0.0.7', '::ffff:10.0.0.7', '64:ff9b::a00:7', '64:ff9b:1::a00:7', '2002:a00:7::1']);
