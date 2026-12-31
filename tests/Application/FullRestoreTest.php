<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Backup\DatabaseBackup;
use App\Backup\FullRestore;
use App\Storage\Storages;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Asset\Packages;
use Symfony\Component\Filesystem\Filesystem;

/** app:restore on real files: what it puts back, and what it refuses. */
class FullRestoreTest extends TestCase
{
    private string $dir;
    private Connection $connection;
    private FullRestore $restore;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/restore-test-' . bin2hex(random_bytes(4));
        mkdir($this->dir . '/data', 0777, true);
        $this->connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'path' => $this->database('data/db.sqlite', [])]);
        $this->restore = new FullRestore($this->connection, new DatabaseBackup($this->connection), new Storages(new Packages(), $this->dir));
    }

    protected function tearDown(): void
    {
        $this->connection->close();
        (new Filesystem())->remove($this->dir);
    }

    public function testRestoresTheDatabaseAndTheFiles(): void
    {
        $zip = $this->zip(['Acme'], [
            'uploads/media/assets/media/logo.png' => 'png', 'uploads/files/contract.pdf' => 'pdf',
            'uploads/media/index.php' => '<?php', 'uploads/media/assets/shell.php' => '<?php', 'uploads/files/../../escape.txt' => 'x', 'uploads/files/.htaccess' => 'x',
        ]);
        $this->assertSame([], $this->restore->check($zip)['problems']);
        $this->assertTrue($this->restore->isEmpty(), 'A check changes nothing.');

        $result = $this->restore->restore($zip);
        $this->assertSame('Acme', $this->connection->fetchOne('SELECT username FROM prospect'));
        $this->assertSame([2, 4], [$result['uploads'], \count($result['skipped'])]);
        $this->assertStringEqualsFile($this->dir . '/public/assets/media/logo.png', 'png');
        $this->assertStringEqualsFile($this->dir . '/storage/files/contract.pdf', 'pdf');
        $this->assertFileDoesNotExist($this->dir . '/public/index.php');
        $this->assertFileDoesNotExist($this->dir . '/escape.txt');
        $this->assertFileExists($result['backup']);
    }

    public function testRecordsAreOnlyReplacedWhenAsked(): void
    {
        $this->connection->executeStatement("INSERT INTO prospect (username) VALUES ('Mine')");
        $zip = $this->zip(['Theirs']);
        try {
            $this->restore->restore($zip);
            $this->fail();
        } catch (\LogicException) {
            $this->assertSame('Mine', $this->connection->fetchOne('SELECT username FROM prospect'));
        }
        $backup = $this->restore->restore($zip, true)['backup'];
        $this->assertSame('Theirs', $this->connection->fetchOne('SELECT username FROM prospect'));
        $previous = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'path' => $backup]);
        $this->assertSame('Mine', $previous->fetchOne('SELECT username FROM prospect'));
        $previous->close();
    }

    public function testRefusesWhatIsNotAFullExport(): void
    {
        file_put_contents($this->dir . '/a.zip', 'not a zip');
        $this->assertNotSame([], $this->restore->check($this->dir . '/a.zip')['problems']);
        foreach (['README.txt' => 'hello', 'database.sqlite' => 'not a database, but long enough to be read as one'] as $name => $content) {
            $zip = new \ZipArchive();
            $zip->open($this->dir . '/b.zip', \ZipArchive::CREATE | \ZipArchive::OVERWRITE);
            $zip->addFromString($name, $content);
            $zip->close();
            $this->assertNotSame([], $this->restore->check($this->dir . '/b.zip')['problems'], $name);
        }
        $this->expectException(\InvalidArgumentException::class);
        $this->restore->restore($this->dir . '/b.zip', true);
    }

    /** @param list<string> $clients */
    private function database(string $name, array $clients): string
    {
        $path = $this->dir . '/' . $name;
        $pdo = new \PDO('sqlite:' . $path);
        foreach (['user', 'prospect', 'quote', 'contact', 'supplier', 'expense', 'product', 'deal'] as $table) {
            $pdo->exec("CREATE TABLE $table (id INTEGER PRIMARY KEY, username VARCHAR(255))");
        }
        foreach ($clients as $client) {
            $pdo->prepare('INSERT INTO prospect (username) VALUES (?)')->execute([$client]);
        }

        return $path;
    }

    /**
     * @param list<string>          $clients
     * @param array<string, string> $files
     */
    private function zip(array $clients, array $files = []): string
    {
        $zip = new \ZipArchive();
        $zip->open($this->dir . '/export.zip', \ZipArchive::CREATE | \ZipArchive::OVERWRITE);
        $zip->addFile($this->database('source.sqlite', $clients), 'database.sqlite');
        foreach ($files as $name => $content) {
            $zip->addFromString($name, $content);
        }
        $zip->close();

        return $this->dir . '/export.zip';
    }
}
