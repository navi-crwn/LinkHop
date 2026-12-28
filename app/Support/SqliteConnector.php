<?php

namespace App\Support;

use Illuminate\Database\Connectors\SQLiteConnector as BaseConnector;
use PDO;
use PDOException;

/**
 * SQLite takes one writer at a time. A transaction that starts by reading (DEFERRED, the default) and then writes cannot
 * wait for its turn: SQLite answers "database is locked" at once, whatever the busy timeout. The queue worker works like
 * that, and Laravel marks the job it was about to take as failed, so a click was lost. IMMEDIATE asks for the turn at the
 * start and waits. Laravel's own `transaction_mode` does this from PHP 8.4 on; this class does the same on PHP 8.3.
 */
class SqliteConnector extends BaseConnector
{
    /**
     * The first connection after an update changes the file to WAL, for everybody and for good. SQLite refuses that while
     * another program is in the middle of something: then go on as it is, and a later connection does it.
     */
    protected function configureJournalMode($connection, array $config): void
    {
        try {
            parent::configureJournalMode($connection, $config);
        } catch (PDOException) {
        }
    }

    protected function createPdoConnection($dsn, $username, #[\SensitiveParameter] $password, $options)
    {
        if (PHP_VERSION_ID >= 80400) {
            return parent::createPdoConnection($dsn, $username, $password, $options);
        }

        return new class($dsn, $username, $password, $options) extends PDO
        {
            private bool $open = false;

            public function beginTransaction(): bool
            {
                $this->exec('BEGIN IMMEDIATE TRANSACTION');

                return $this->open = true;
            }

            public function commit(): bool
            {
                $this->exec('COMMIT');
                $this->open = false;

                return true;
            }

            public function rollBack(): bool
            {
                $this->open = false;
                $this->exec('ROLLBACK');

                return true;
            }

            public function inTransaction(): bool
            {
                return $this->open;
            }
        };
    }
}
