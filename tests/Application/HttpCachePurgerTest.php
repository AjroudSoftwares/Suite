<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Entity\Service;
use App\EventListener\HttpCachePurger;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Filesystem\Filesystem;

/** The public pages' cache is emptied when their content changes, and never keeps a page rendered before the commit. */
class HttpCachePurgerTest extends KernelTestCase
{
    public function testAPageCachedBeforeTheCommitDoesNotStay(): void
    {
        static::bootKernel();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $purger = static::getContainer()->get(HttpCachePurger::class);
        $page = static::getContainer()->getParameter('app.http_cache_dir') . '/purger-test/page';
        $service = $em->getRepository(Service::class)->findOneBy([]);
        $this->assertNotNull($service);

        $em->wrapInTransaction(function () use ($em, $service, $page): void {
            new Filesystem()->dumpFile($page, 'old');
            $service->setDisabled(!$service->isDisabled());
            $em->flush();
            $this->assertFileDoesNotExist($page);
            new Filesystem()->dumpFile($page, 'old'); // a visitor, before the commit
        });
        $purger->afterCommit();
        $this->assertFileDoesNotExist($page);

        new Filesystem()->dumpFile($page, 'new');
        $purger->afterCommit();
        $this->assertFileExists($page, 'emptied once only');
        new Filesystem()->remove(\dirname($page));
    }
}
