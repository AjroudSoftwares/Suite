<?php

declare(strict_types=1);

namespace App\Tests\Unit\Backup;

use App\Backup\DatabaseBackup;
use Doctrine\DBAL\DriverManager;
use PHPUnit\Framework\TestCase;

final class DatabaseBackupTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/db-backup-test-' . bin2hex(random_bytes(4));
        mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->dir . '/{,backups/}*', GLOB_BRACE) ?: [] as $file) {
            is_file($file) && unlink($file);
        }
        @rmdir($this->dir . '/backups');
        @rmdir($this->dir);
    }

    public function testLocalCopyIsAReadableDatabaseAndOldCopiesArePruned(): void
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'path' => $this->dir . '/db.sqlite']);
        $connection->executeStatement('CREATE TABLE t (v TEXT)');
        $connection->executeStatement("INSERT INTO t VALUES ('kept')");
        $backups = new DatabaseBackup($connection);

        mkdir($this->dir . '/backups');
        touch($old = $this->dir . '/backups/db-2000-01-01_000000.sqlite', time() - 20 * 86400);
        $result = $backups->createLocal(keepDays: 14);

        $this->assertFileDoesNotExist($old);
        $this->assertSame(1, $result['deleted']);
        $copy = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'path' => $result['file']]);
        $this->assertSame('kept', $copy->fetchOne('SELECT v FROM t'));
        $copy->close();
        $this->assertSame([basename($result['file'])], array_column($backups->localBackups(), 'name'));
        $this->assertFalse($backups->isOffsiteConfigured());
    }

    public function testInMemoryDatabaseHasNothingToBackUp(): void
    {
        $backups = new DatabaseBackup(DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]));

        $this->assertNull($backups->databasePath());
        $this->assertSame([], $backups->localBackups());
        $this->expectException(\RuntimeException::class);
        $backups->createLocal();
    }
}
