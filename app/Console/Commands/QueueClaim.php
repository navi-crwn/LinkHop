<?php

namespace App\Console\Commands;

use App\Jobs\ActivateAtHub;
use App\Jobs\LogLinkClick;
use App\Jobs\SendWebhook;
use App\Jobs\SuspendAtHub;
use App\Mail\LinkDestinationBroken;
use App\Mail\ShortLinkMigrationNotice;
use Illuminate\Console\Command;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/**
 * The hub, LinkHop and BioHop share one `jobs` table and once all used the queue "default". Each has its own queue now.
 * This moves what LinkHop still has waiting in the old one, and nothing else: working that queue off here would take the
 * jobs of the other apps too. Can be run again.
 */
class QueueClaim extends Command
{
    /** Jobs only LinkHop has. Not QueueHeartbeat: the hub and BioHop have one too, and a new one comes every two minutes. */
    private const OURS = [LogLinkClick::class, SendWebhook::class, SuspendAtHub::class, ActivateAtHub::class, LinkDestinationBroken::class, ShortLinkMigrationNotice::class];

    protected $signature = 'queue:claim {from=default : The queue this app used before}';

    protected $description = "Move this app's waiting jobs from the queue the HOP apps used to share to its own";

    public function handle(): int
    {
        $from = (string) $this->argument('from');
        $connection = (string) config('queue.default');
        $config = (array) config("queue.connections.{$connection}");
        $own = (string) ($config['queue'] ?? $from);
        if ($own === $from || ! in_array($config['driver'] ?? '', ['database', 'redis'], true)) {
            $this->info('Nothing to move.');

            return self::SUCCESS;
        }
        if ($config['driver'] === 'redis') {
            // Redis keys carry the name of the app, so everything in there is LinkHop's: work it off.
            return $this->call('queue:work', ['connection' => $connection, '--queue' => $from, '--stop-when-empty' => true, '--max-time' => 60, '--tries' => 3]);
        }
        $moved = 0;
        $jobs = fn () => DB::connection($config['connection'] ?? null)->table($config['table']);
        // A job a worker holds is left to it, unless that worker is long gone.
        $free = fn ($query) => $query->whereNull('reserved_at')->orWhere('reserved_at', '<', now()->subSeconds((int) $config['retry_after'])->timestamp);
        $jobs()->where('queue', $from)->where($free)->orderBy('id')->chunkById(500, function ($rows) use ($jobs, $free, $own, &$moved) {
            $mine = $rows->filter(fn ($row) => $this->isOurs((string) $row->payload))->pluck('id');
            $moved += $jobs()->whereIn('id', $mine)->where($free)->update(['queue' => $own, 'reserved_at' => null]);
        });
        $this->info("Moved {$moved} waiting jobs from the queue {$from} to {$own}.");

        return self::SUCCESS;
    }

    /** A job that only this app has, and, when the job is encrypted, readable with this app's key. */
    private function isOurs(string $payload): bool
    {
        $job = json_decode($payload, true);
        $command = $job['data']['command'] ?? null;
        if (! is_string($command) || ! in_array($job['displayName'] ?? '', self::OURS, true)) {
            return false;
        }
        if (str_starts_with($command, 'O:')) {
            return true;
        }
        try {
            Crypt::decrypt($command);

            return true;
        } catch (DecryptException) {
            return false;
        }
    }
}
