<?php

use App\Jobs\ActivateAtHub;
use App\Jobs\LogLinkClick;
use App\Jobs\QueueHeartbeat;
use App\Models\HopApp;
use App\Models\Link;
use App\Support\HopSignature;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/*
| The hub, LinkHop and BioHop share one jobs table. With one queue name a worker took the jobs of the other apps: it cannot
| read them, and a click that the hub's worker took was lost.
*/

beforeEach(fn () => config(['queue.default' => 'database']));

/** A job of another app: a class this app does not have, or one it has, encrypted with another key. */
function foreignJob(string $class, string $command, ?int $reservedAt = null): int
{
    return DB::table('jobs')->insertGetId(['queue' => 'default', 'attempts' => 0, 'reserved_at' => $reservedAt, 'available_at' => time(), 'created_at' => time(),
        'payload' => json_encode(['uuid' => 'x', 'displayName' => $class, 'job' => 'Illuminate\\Queue\\CallQueuedHandler@call', 'data' => ['commandName' => $class, 'command' => $command]])]);
}

test('jobs go to the queue of this app', function () {
    QueueHeartbeat::dispatch();
    expect(DB::table('jobs')->pluck('queue')->all())->toBe(['linkhop'])
        ->and((include config_path('queue.php'))['connections']['redis']['queue'])->toBe('linkhop');
});

test('what waits in the old shared queue is taken over, and the jobs of the other apps stay where they are', function () {
    Http::fake();
    $link = Link::create(['slug' => 'clicked', 'target_url' => 'https://example.com', 'status' => 'active']);
    LogLinkClick::dispatch($link->id, '203.0.113.7', null, 'Mozilla/5.0 (X11; Linux x86_64) Firefox/130.0')->onQueue('default');
    ActivateAtHub::dispatch(5, 'x')->onQueue('default')->delay(600);
    $other = new Encrypter(random_bytes(32), 'AES-256-CBC');
    $theirs = [
        foreignJob('App\\Jobs\\SendHopEvent', 'O:21:"App\\Jobs\\SendHopEvent":0:{}'),
        foreignJob(LogLinkClick::class, $other->encrypt(serialize(new LogLinkClick(1, '203.0.113.7', null, null)))),
        foreignJob('Broken', ''),
        foreignJob(QueueHeartbeat::class, serialize(new QueueHeartbeat)),   // the hub and BioHop have a job of this name too
    ];
    $held = foreignJob(QueueHeartbeat::class, serialize(new QueueHeartbeat), time());
    $left = foreignJob(ActivateAtHub::class, serialize(new ActivateAtHub(6, 'x')), time() - 3600);
    DB::table('jobs')->where('id', $left)->update(['available_at' => time() + 600]);

    $this->artisan('queue:claim')->expectsOutputToContain('Moved 3 waiting jobs from the queue default to linkhop.')->assertSuccessful();
    expect(DB::table('jobs')->where('queue', 'default')->pluck('id')->all())->toBe([...$theirs, $held])
        ->and(DB::table('jobs')->where('queue', 'linkhop')->count())->toBe(3)
        ->and(DB::table('jobs')->find($left)->reserved_at)->toBeNull();
    $this->artisan('queue:claim')->expectsOutputToContain('Moved 0 waiting jobs')->assertSuccessful();

    $this->artisan('queue:work', ['--stop-when-empty' => true, '--memory' => 2048])->assertSuccessful(); // the whole suite runs in this one process
    expect($link->fresh()->clicks)->toBe(1)->and(DB::table('jobs')->where('queue', 'default')->count())->toBe(5)->and(DB::table('failed_jobs')->count())->toBe(0);
});

test('the first minute after an update takes over what waits', function () {
    $event = collect(app(Schedule::class)->events())->first(fn ($event) => str_contains((string) $event->command, 'queue:claim'));
    expect($event->expression)->toBe('* * * * *');
});

test('with the old queue name in .env there is nothing to move', function () {
    config(['queue.connections.database.queue' => 'default']);
    QueueHeartbeat::dispatch();
    $this->artisan('queue:claim')->expectsOutputToContain('Nothing to move')->assertSuccessful();
    expect(DB::table('jobs')->pluck('queue')->all())->toBe(['default']);
});

test('Imperium sees the backlog of this app, not of the ones it shares the tables with', function () {
    HopApp::factory()->imperium($key = 'imperium-secret-that-is-long-enough-1234')->create();
    QueueHeartbeat::dispatch();
    foreignJob('App\\Jobs\\SendHopEvent', 'O:0:{}');
    foreach (['hub', 'linkhop'] as $queue) {
        DB::table('failed_jobs')->insert(['uuid' => $queue, 'connection' => 'database', 'queue' => $queue, 'payload' => '{}', 'exception' => 'x']);
    }
    $ts = (string) time();
    $nonce = HopSignature::b64(random_bytes(16));
    $signature = HopSignature::b64(hash_hmac('sha256', HopSignature::stringToSign('imperium', $ts, $nonce, 'GET', '/api/hop/x/queue', ''), $key, true));
    $this->withHeaders(['X-HOP-App' => 'imperium', 'X-HOP-Timestamp' => $ts, 'X-HOP-Nonce' => $nonce, 'X-HOP-Actor' => '7', 'X-HOP-Signature' => $signature])
        ->get('/api/hop/x/queue')->assertOk()->assertJsonPath('data.pending', 1)->assertJsonPath('data.failed', 1);
});

test('the installer and the updater give the app its own queue', function () {
    expect(file_get_contents(base_path('.env.example')))->toContain("\nDB_QUEUE=linkhop\n")
        ->and(file_get_contents(base_path('install.sh')))->toContain('set_env .env DB_QUEUE linkhop')
        ->and(file_get_contents(base_path('update.sh')))->toContain('set_env .env DB_QUEUE linkhop')->toContain('artisan queue:claim');
});
