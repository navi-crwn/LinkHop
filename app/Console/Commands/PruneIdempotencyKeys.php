<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class PruneIdempotencyKeys extends Command
{
    protected $signature = 'idempotency:prune';

    protected $description = 'Delete API idempotency keys and the progress of CSV imports older than 24 hours';

    public function handle(): int
    {
        $this->info(DB::table('api_idempotency_keys')->where('expires_at', '<=', now())->delete().' keys deleted.');
        DB::table('link_import_runs')->where('updated_at', '<=', now()->subDay())->delete();

        return self::SUCCESS;
    }
}
