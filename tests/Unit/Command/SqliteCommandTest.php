<?php

namespace App\Tests\Unit\Command;

use App\Backup\BrokenLinks;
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

    public function testListsLinksToRecordsThatNoLongerExist(): void
    {
        $pdo = new \PDO('sqlite:' . $this->db);
        $pdo->exec('PRAGMA journal_mode = DELETE');
        $pdo->exec('CREATE TABLE child (id INTEGER PRIMARY KEY, parent_id INTEGER REFERENCES t (id), other_id INTEGER REFERENCES t (id))');
        $pdo->exec('INSERT INTO child (parent_id, other_id) VALUES (1, 2), (98, NULL), (99, 1)');
        $pdo = null;

        $tester = $this->tester();
        $tester->execute([]);
        $this->assertMatchesRegularExpression('/child\.parent_id\s+t\s+2\s/', $tester->getDisplay());
        $this->assertStringNotContainsString('child.other_id', $tester->getDisplay());
        $this->assertStringContainsString('Database looks healthy', $tester->getDisplay(), 'the nightly backup must not fail for this');
    }

    public function testRepairsLinksAfterABackup(): void
    {
        $pdo = new \PDO('sqlite:' . $this->db);
        $pdo->exec('PRAGMA journal_mode = DELETE');
        $pdo->exec('CREATE TABLE optional (id INTEGER PRIMARY KEY, t_id INTEGER REFERENCES t (id))');
        $pdo->exec('CREATE TABLE owned (id INTEGER PRIMARY KEY, t_id INTEGER NOT NULL REFERENCES t (id) ON DELETE CASCADE)');
        $pdo->exec('CREATE TABLE owned_child (id INTEGER PRIMARY KEY, owned_id INTEGER NOT NULL REFERENCES owned (id) ON DELETE CASCADE)');
        $pdo->exec('CREATE TABLE linking (t_id INTEGER NOT NULL REFERENCES t (id), optional_id INTEGER NOT NULL REFERENCES optional (id), PRIMARY KEY (t_id, optional_id))');
        $pdo->exec('CREATE TABLE required (id INTEGER PRIMARY KEY, t_id INTEGER NOT NULL REFERENCES t (id))');
        $pdo->exec('INSERT INTO optional VALUES (1, 1), (2, 99)');
        $pdo->exec('INSERT INTO owned VALUES (1, 1), (2, 99)');
        $pdo->exec('INSERT INTO owned_child VALUES (1, 1), (2, 2)');
        $pdo->exec('INSERT INTO linking VALUES (1, 1), (99, 1)');
        $pdo->exec('INSERT INTO required VALUES (1, 1), (2, 99)');
        $pdo = null;

        $tester = $this->tester();
        $tester->execute(['--repair-links' => true]);
        $this->assertStringContainsString('1 emptied, 3 record(s) deleted, 1 left', $tester->getDisplay());

        $rows = fn (string $table, ?string $file = null): array => (new \PDO('sqlite:' . ($file ?? $this->db)))->query("SELECT * FROM $table")->fetchAll(\PDO::FETCH_NUM);
        $this->assertSame([[1, 1], [2, null]], $rows('optional'));
        $this->assertSame([[1, 1]], $rows('owned'));
        $this->assertSame([[1, 1]], $rows('owned_child'), 'deleting a record also deletes what belongs to it');
        $this->assertSame([[1, 1]], $rows('linking'));
        $this->assertSame([[1, 1], [2, 99]], $rows('required'), 'a required link without a rule is not touched');
        $backups = glob($this->dir . '/backups/db-*.sqlite');
        $this->assertCount(1, $backups);
        $this->assertCount(2, $rows('owned', $backups[0]), 'the backup holds what was deleted');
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

        return new CommandTester(new SqliteCommand($connection, new DatabaseBackup($connection), new BrokenLinks($connection)));
    }
}
