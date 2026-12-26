<?php

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;

/*
|--------------------------------------------------------------------------
| Tables LinkHop shares with the hub and BioHop may already be there
|--------------------------------------------------------------------------
| The hub creates ip_bans, domain_blacklist, abuse_reports and abuse_flags (so BioHop works without LinkHop), and
| BioHop creates the bio tables. Adding LinkHop to such a hub ran these migrations again and stopped on "table
| already exists" (INST-02, INST-03). Each one must do nothing when its table, or its column, is there already.
*/

test('the moderation tables are left alone when the hub made them first', function () {
    foreach ([
        '2025_11_19_023000_create_ip_bans_table.php' => 'ip_bans',
        '2025_11_22_141435_create_domain_blacklist_table.php' => 'domain_blacklist',
        '2025_11_19_041000_create_abuse_reports_table.php' => 'abuse_reports',
        '2026_10_14_000002_create_abuse_flags_table.php' => 'abuse_flags',
    ] as $file => $table) {
        expect(Schema::hasTable($table))->toBeTrue();
        $migration = require database_path('migrations/'.$file);
        $migration->up();   // threw "table already exists" before
        expect(Schema::hasTable($table))->toBeTrue();
    }
});

test('every migration of the old bio module runs again without an error when BioHop made the tables first', function () {
    $files = File::files(base_path('packages/bio/database/migrations'));
    expect($files)->not->toBeEmpty();
    foreach ($files as $file) {
        $migration = require $file->getPathname();
        $migration->up();   // create_bio_pages_table and the column migrations threw before
    }
    expect(Schema::hasTable('bio_pages'))->toBeTrue()->and(Schema::hasTable('bio_links'))->toBeTrue();
});

test('a new LinkHop install keeps the old bio module off (bio pages are BioHop\'s)', function () {
    expect(File::get(base_path('.env.example')))->toContain("\nBIO_ENABLED=false\n")
        ->and(File::get(base_path('install.sh')))->toContain('set_env .env BIO_ENABLED false');
});
