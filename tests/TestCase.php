<?php

namespace Tests;

use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Schema;

abstract class TestCase extends BaseTestCase
{
    use RefreshDatabase {
        migrateDatabases as private runMigrations;
    }

    /**
     * The account tables (users, api_tokens, …) belong to the hub and are not
     * migrated by this app any more; the tests build them from the archived
     * migrations so the schema looks like the shared database.
     */
    protected function beforeRefreshingDatabase()
    {
        $this->app['migrator']->path(database_path('migrations-archive'));
    }

    /**
     * Columns the hub added to the shared tables after this app stopped migrating them. They are added with the
     * migrations and not in a test: MariaDB ends the transaction a test runs in when a table changes.
     */
    protected function migrateDatabases()
    {
        $this->runMigrations();
        if (! Schema::hasColumn('api_tokens', 'scopes')) {
            Schema::table('api_tokens', fn ($t) => $t->json('scopes')->nullable()->after('rate_limit'));
        }
    }

    /**
     * Points storage_path() at an empty folder for this test only, for tests that write there (storage/app/changelog.json):
     * with --parallel the other processes read the real folder at the same moment.
     */
    protected function useOwnStorage(): string
    {
        $dir = sys_get_temp_dir().'/linkhop-test-'.bin2hex(random_bytes(6));
        mkdir($dir.'/app', 0775, true);
        $this->app->useStoragePath($dir);
        $this->beforeApplicationDestroyed(fn () => (new Filesystem)->deleteDirectory($dir));

        return $dir;
    }
}
