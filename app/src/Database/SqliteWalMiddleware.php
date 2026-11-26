<?php

declare(strict_types=1);

namespace App\Database;

use Doctrine\DBAL\Driver;
use Doctrine\DBAL\Driver\Middleware;
use Doctrine\DBAL\Driver\Connection as DriverConnection;
use Doctrine\DBAL\Driver\Middleware\AbstractDriverMiddleware;

/**
 * Passe SQLite en journal WAL : une lecture (écran, API) n'est plus bloquée par une écriture longue (collecte, scan).
 *
 * Le mode est enregistré dans le fichier de base : des fichiers `-wal` et `-shm` apparaissent à côté. Le délai d'attente
 * d'un verrou reste celui de PDO (60 s).
 */
final class SqliteWalMiddleware implements Middleware
{
    public function wrap(Driver $driver): Driver
    {
        return new class ($driver) extends AbstractDriverMiddleware {
            public function connect(
                #[\SensitiveParameter]
                array $params
            ): DriverConnection {
                $connection = parent::connect($params);

                if (str_contains((string) ($params['driver'] ?? ''), 'sqlite')) {
                    try {
                        $connection->query('PRAGMA journal_mode = WAL')->fetchOne();
                    } catch (Driver\Exception) {
                        // Base occupée ou en lecture seule : on garde le mode courant, sans bloquer l'application.
                    }
                }

                return $connection;
            }
        };
    }
}
