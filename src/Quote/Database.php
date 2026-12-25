<?php

namespace App\Quote;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Tools\DsnParser;

/** Postgres when DATABASE_URL is set, for hosts that don't keep local files. Otherwise a SQLite file. */
final class Database
{
    public static function connect(string $url, string $file): Connection
    {
        return DriverManager::getConnection('' === $url
            ? ['driver' => 'pdo_sqlite', 'path' => $file]
            : new DsnParser(['postgres' => 'pdo_pgsql', 'postgresql' => 'pdo_pgsql'])->parse($url));
    }
}
