<?php

declare(strict_types=1);

namespace App\Tests\Unit\Command;

use App\Command\MigrateCommand;
use App\Doctrine\ForeignKeysMiddleware;
use Doctrine\DBAL\Configuration as ConnectionConfiguration;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
use Doctrine\Migrations\Configuration\Configuration;
use Doctrine\Migrations\Configuration\Connection\ExistingConnection;
use Doctrine\Migrations\Configuration\Migration\ExistingConfiguration;
use Doctrine\Migrations\DependencyFactory;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Console\Style\SymfonyStyle;

class MigrateCommandTest extends TestCase
{
    /** Without the switch, DROP TABLE on an enforced parent deletes every record that depends on it. */
    public function testRebuildingATableKeepsTheRecordsThatDependOnIt(): void
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true], (new ConnectionConfiguration())->setMiddlewares([new ForeignKeysMiddleware()]));
        $connection->executeStatement('CREATE TABLE parent (id INTEGER PRIMARY KEY)');
        $connection->executeStatement('CREATE TABLE child (id INTEGER PRIMARY KEY, parent_id INTEGER NOT NULL REFERENCES parent (id) ON DELETE CASCADE)');
        $connection->executeStatement('INSERT INTO parent VALUES (1)');
        $connection->executeStatement('INSERT INTO child VALUES (1, 1)');
        $configuration = new Configuration();
        $configuration->addMigrationClass(RebuildParent::class);
        $migrations = DependencyFactory::fromConnection(new ExistingConfiguration($configuration), new ExistingConnection($connection));

        $status = (new MigrateCommand($migrations, $connection))(new SymfonyStyle(new ArrayInput([]), $output = new BufferedOutput()));

        $this->assertSame(Command::SUCCESS, $status, $output->fetch());
        $this->assertSame(['id', 'note'], $connection->fetchFirstColumn("SELECT name FROM pragma_table_info('parent')"));
        $this->assertSame(1, (int) $connection->fetchOne('SELECT COUNT(*) FROM child'));
        $this->assertSame(1, (int) $connection->fetchOne('PRAGMA foreign_keys'), 'on again afterwards');
        $connection->executeStatement('DELETE FROM parent');
        $this->assertSame(0, (int) $connection->fetchOne('SELECT COUNT(*) FROM child'));
    }
}

final class RebuildParent extends AbstractMigration
{
    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TEMPORARY TABLE __temp__parent AS SELECT id FROM parent');
        $this->addSql('DROP TABLE parent');
        $this->addSql('CREATE TABLE parent (id INTEGER PRIMARY KEY, note TEXT)');
        $this->addSql('INSERT INTO parent (id) SELECT id FROM __temp__parent');
        $this->addSql('DROP TABLE __temp__parent');
    }
}
