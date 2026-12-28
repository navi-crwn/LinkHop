<?php

use App\Jobs\QueueHeartbeat;
use Illuminate\Database\QueryException;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;

/*
| SQLite, the installer's default: the web server, the worker and the scheduler of three apps write to one file. A
| transaction that read before it wrote got "database is locked" at once, and the queue then failed the job: a lost click.
*/

beforeEach(function () {
    $this->file = tempnam(sys_get_temp_dir(), 'lk');
    foreach (['one', 'two'] as $name) {
        // settings as shipped, but nobody waits: the test holds both ends itself
        config(["database.connections.$name" => ['database' => $this->file, 'busy_timeout' => 0] + (include config_path('database.php'))['connections']['sqlite']]);
    }
    Schema::connection('one')->create('jobs', function ($table) {
        $table->id();
        $table->string('queue');
        $table->longText('payload');
        $table->unsignedTinyInteger('attempts');
        $table->unsignedInteger('reserved_at')->nullable();
        $table->unsignedInteger('available_at');
        $table->unsignedInteger('created_at');
    });
});
afterEach(function () {
    foreach (['one', 'two'] as $name) {
        DB::purge($name);
    }
    foreach (['', '-wal', '-shm'] as $end) {
        @unlink($this->file.$end);
    }
});

test('a job stays in the queue when another program is writing just then', function () {
    config(['queue.default' => 'database', 'queue.connections.database.connection' => 'two']);
    QueueHeartbeat::dispatch();
    Event::fake([JobFailed::class]);

    DB::connection('one')->beginTransaction();
    DB::connection('one')->table('jobs')->where('id', 0)->update(['attempts' => 1]);
    expect(fn () => Queue::connection('database')->pop())->toThrow(Exception::class, 'database is locked');
    Event::assertNotDispatched(JobFailed::class);
    DB::connection('one')->commit();

    expect(DB::connection('one')->table('jobs')->count())->toBe(1)
        ->and(Queue::connection('database')->pop()?->resolveName())->toBe(QueueHeartbeat::class);
});

test('a transaction asks for its turn at the start, and reading never waits', function () {
    DB::connection('one')->beginTransaction();
    expect(DB::connection('two')->table('jobs')->count())->toBe(0)
        ->and(fn () => DB::connection('two')->transaction(fn () => 1))->toThrow(Exception::class, 'database is locked');
    DB::connection('one')->rollBack();
    expect(DB::connection('two')->transaction(fn () => 1))->toBe(1)
        ->and(DB::connection('one')->selectOne('pragma journal_mode')->journal_mode)->toBe('wal')
        ->and((int) DB::connection('one')->selectOne('pragma synchronous')->synchronous)->toBe(1);
});

test('a file that is in use just now is changed to the new mode later, and nobody gets an error', function () {
    DB::purge('two');
    DB::connection('one')->statement('pragma journal_mode = DELETE');
    DB::connection('one')->getPdo()->exec('BEGIN EXCLUSIVE');
    expect(DB::connection('two')->getPdo())->toBeInstanceOf(PDO::class);
    DB::connection('one')->getPdo()->exec('COMMIT');
    DB::purge('one');
    DB::purge('two');
    expect(DB::connection('two')->selectOne('pragma journal_mode')->journal_mode)->toBe('wal');
});

test('transactions inside each other, going back and going on after an error work as before', function () {
    $db = DB::connection('one');
    $add = fn (string $queue) => $db->table('jobs')->insert(['queue' => $queue, 'payload' => '', 'attempts' => 0, 'available_at' => 1, 'created_at' => 1]);
    $db->transaction(function () use ($db, $add) {
        $add('outer');
        rescue(fn () => $db->transaction(function () use ($add) {
            $add('inner');
            throw new RuntimeException;
        }), report: false);
    });
    rescue(fn () => $db->transaction(function () use ($add) {
        $add('gone');
        throw new RuntimeException;
    }), report: false);
    expect(fn () => $db->transaction(fn () => $db->statement('insert into nothing values (1)')))->toThrow(QueryException::class);
    $db->transaction(fn () => $add('last'));

    expect($db->table('jobs')->pluck('queue')->all())->toBe(['outer', 'last'])->and($db->getPdo()->inTransaction())->toBeFalse();
});
