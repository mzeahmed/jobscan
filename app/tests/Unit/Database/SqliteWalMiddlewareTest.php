<?php

declare(strict_types=1);

namespace App\Tests\Unit\Database;

use PHPUnit\Framework\TestCase;
use Doctrine\DBAL\Configuration;
use Doctrine\DBAL\DriverManager;
use App\Database\SqliteWalMiddleware;

final class SqliteWalMiddlewareTest extends TestCase
{
    public function testAFileDatabaseIsOpenedInWalModeWithALockTimeout(): void
    {
        $path = sys_get_temp_dir() . '/jobscan-wal-' . bin2hex(random_bytes(6)) . '.db';
        $configuration = new Configuration()->setMiddlewares([new SqliteWalMiddleware()]);

        try {
            $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'path' => $path], $configuration);

            self::assertSame('wal', $connection->fetchOne('PRAGMA journal_mode'));
            self::assertGreaterThanOrEqual(5000, (int) $connection->fetchOne('PRAGMA busy_timeout'));
            $connection->close();
        } finally {
            foreach (glob($path . '*') ?: [] as $file) {
                unlink($file);
            }
        }
    }
}
