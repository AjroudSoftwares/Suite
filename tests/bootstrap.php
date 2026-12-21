<?php

use App\DataFixtures\ServicesFixtures;
use App\Kernel;
use DAMA\DoctrineTestBundle\Doctrine\DBAL\StaticDriver;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Component\Dotenv\Dotenv;

require dirname(__DIR__).'/vendor/autoload.php';

if (file_exists(dirname(__DIR__).'/config/bootstrap.php')) {
    require dirname(__DIR__).'/config/bootstrap.php';
} elseif (method_exists(Dotenv::class, 'bootEnv')) {
    (new Dotenv())->bootEnv(dirname(__DIR__).'/.env');
}

/*
 * The test database is an in-memory SQLite DB (see .env.test). It only lives as long as its PDO
 * connection, so it must be created inside the PHPUnit process. DAMA's static driver keeps a single
 * connection for the whole run and wraps every test in a transaction that is rolled back afterwards,
 * so the schema + fixtures created here are shared by all tests and never mutated between them.
 */
StaticDriver::setKeepStaticConnections(true);

$kernel = new Kernel('test', true);
$kernel->boot();
$container = $kernel->getContainer()->get('test.service_container');

/** @var EntityManagerInterface $em */
$em = $container->get('doctrine.orm.entity_manager');
(new SchemaTool($em))->createSchema($em->getMetadataFactory()->getAllMetadata());
// The core's fixtures (ServicesFixtures: the admin, services) and the enabled modules' own, in dependency order.
foreach ($container->get('doctrine.fixtures.loader')->getFixtures() as $fixture) {
    $fixture->load($em);
}

// StaticDriver opened a transaction on connect: commit it so the data survives per-test rollbacks.
StaticDriver::commit();
// SQLite ignores this pragma inside a transaction, so ForeignKeysMiddleware could not turn it on for this connection.
$em->getConnection()->executeStatement('PRAGMA foreign_keys = ON');

// Tests of the real error page boot a non-debug kernel, whose container never checks its freshness: it kept old
// service definitions until the cache was cleared. Rebuild it whenever the debug container (just checked) is newer.
$debugContainer = $kernel->getCacheDir() . '/App_KernelTestDebugContainer.php';
$plainContainer = $kernel->getCacheDir() . '/App_KernelTestContainer.php';
if (is_file($plainContainer) && filemtime($plainContainer) < filemtime($debugContainer)) {
    unlink($plainContainer);
}

$kernel->shutdown();
unset($kernel, $container, $em, $debugContainer, $plainContainer);
