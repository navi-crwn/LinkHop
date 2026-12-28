<?php

use App\Support\OwnAddress;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The report form kept the address of the page but not which short link it was. A guest link with an open report could
 * be claimed, and the list of reports on a link stayed empty. Fills the name in for reports that are still open.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('abuse_reports') || ! Schema::hasTable('links')) {
            return;
        }
        DB::table('abuse_reports')->whereIn('status', ['open', 'investigating'])->whereNotNull('url')
            ->where(fn ($q) => $q->whereNull('slug')->orWhere('slug', ''))
            ->when(Schema::hasColumn('abuse_reports', 'source'), fn ($q) => $q->where('source', 'linkhop'))
            ->select(['id', 'url'])->chunkById(500, function ($rows) {
                foreach ($rows as $row) {
                    if ($name = OwnAddress::linkName((string) $row->url)) {
                        DB::table('abuse_reports')->where('id', $row->id)->update(['slug' => $name]);
                    }
                }
            });
    }

    public function down(): void {}
};
