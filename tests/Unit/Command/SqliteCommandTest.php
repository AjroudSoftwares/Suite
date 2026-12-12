<?php

namespace App\Tests\Unit\Command;

use App\Backup\DatabaseBackup;
use App\Command\SqliteCommand;
use Doctrine\DBAL\DriverManager;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

class SqliteCommandTest extends TestCase
{
    private string $dir;
    private string $db;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/sqlitecmd_' . bin2hex(random_bytes(4));
        mkdir($this->dir);
        $this->db = $this->dir . '/db.sqlite';
        $pdo = new \PDO('sqlite:' . $this->db);
        $pdo->exec('CREATE TABLE t (id INTEGER PRIMARY KEY, v TEXT)');
        $pdo->exec("INSERT INTO t (v) VALUES ('a'), ('b')");
        $pdo->exec('PRAGMA journal_mode = WAL');
        $pdo = null;
    }

    protected function tearDown(): void
    {
        foreach (array_merge(glob($this->dir . '/backups/*') ?: [], glob($this->dir . '/*') ?: []) as $f) {
            is_dir($f) ? @rmdir($f) : @unlink($f);
        }
        @rmdir($this->dir . '/backups');
        @rmdir($this->dir);
    }

    public function testReportFlagsWalAndSwitchesToDelete(): void
    {
        $tester = $this->tester();
        $tester->execute([]);
        $this->assertStringContainsString('WAL is unreliable on network storage', $tester->getDisplay());

        $tester = $this->tester();
        $tester->execute(['--journal-mode' => 'delete']);
        $this->assertStringContainsString('Journal mode switched to "delete"', $tester->getDisplay());
        $this->assertSame('delete', strtolower((new \PDO('sqlite:' . $this->db))->query('PRAGMA journal_mode')->fetchColumn()));
    }

    public function testBackupIsConsistentAndOldBackupsAreRotated(): void
    {
        mkdir($this->dir . '/backups');
        $old = $this->dir . '/backups/db-2000-01-01_000000.sqlite';
        touch($old, time() - 30 * 86400);

        $tester = $this->tester();
        $tester->execute(['--backup' => null, '--keep' => '14']);

        $backups = glob($this->dir . '/backups/db-*.sqlite');
        $this->assertCount(1, $backups, 'the 30-day-old backup is rotated out, the new one is kept');
        $this->assertFileDoesNotExist($old);
        $this->assertSame(2, (int) (new \PDO('sqlite:' . $backups[0]))->query('SELECT COUNT(*) FROM t')->fetchColumn());
        $this->assertStringContainsString('Backup written', $tester->getDisplay());
    }

    public function testRejectsUnknownJournalMode(): void
    {
        $tester = $this->tester();
        $this->assertSame(Command::INVALID, $tester->execute(['--journal-mode' => 'memory']));
    }

    /** @var list<\Doctrine\DBAL\Connection> */
    private array $connections = [];

    private function tester(): CommandTester
    {
        // Close earlier connections: switching the journal mode needs exclusive access to the file.
        foreach ($this->connections as $open) {
            $open->close();
        }
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'path' => $this->db]);
        $this->connections[] = $connection;

        return new CommandTester(new SqliteCommand($connection, new DatabaseBackup($connection)));
    }
}
