<?php

namespace App\Quote;

use Doctrine\DBAL\Connection;

/** The CPQ's own table, separate from anything Pimcore owns. SQLite syntax: the MySQL version needs its own triggers. */
final class Schema
{
    public static function create(Connection $db): void
    {
        $db->executeStatement(<<<'SQL'
            CREATE TABLE IF NOT EXISTS cpq_quote (
              id INTEGER PRIMARY KEY AUTOINCREMENT,
              customer TEXT NOT NULL, project TEXT NOT NULL,
              created_by TEXT NOT NULL, created_at TEXT NOT NULL,
              snapshot TEXT NOT NULL, sha256 TEXT NOT NULL
            )
            SQL);
        foreach (['UPDATE', 'DELETE'] as $change) {
            $db->executeStatement("CREATE TRIGGER IF NOT EXISTS cpq_quote_no_$change BEFORE $change ON cpq_quote BEGIN SELECT RAISE(ABORT, 'Saved quotes cannot be changed'); END");
        }
    }
}
