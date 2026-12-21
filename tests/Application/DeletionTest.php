<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Entity\Admin;
use App\Entity\Client;
use App\Entity\Invoice;
use App\Entity\Meeting;
use App\Entity\Product;
use App\Entity\Service;
use App\Entity\Task;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/** Deleting a record never leaves another one pointing to nothing (ForeignKeysMiddleware, ReleaseLinksListener). */
class DeletionTest extends WebTestCase
{
    private KernelBrowser $browser;
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        $this->browser = static::createClient();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
        $this->browser->loginUser($this->em->getRepository(Admin::class)->findOneBy(['username' => 'admin']));
    }

    public function testAClientWithAnInvoiceCannotBeDeleted(): void
    {
        $this->em->persist($client = (new Client())->setUsername('Kept Co')->setEmail('kept@example.com'));
        $this->em->persist((new Invoice())->setProspect($client));
        $this->em->persist($meeting = $this->meeting()->setProspect($client));
        $this->em->flush();

        $this->delete('client', $client->getId());
        $this->browser->followRedirect();
        $this->assertStringContainsString("d'autres enregistrements l'utilisent", $this->browser->getCrawler()->filter('body')->text());
        $this->assertNotNull($this->reload(Client::class, $client->getId()));
        $this->assertNotNull($this->reload(Meeting::class, $meeting->getId())?->getProspect(), 'nothing changed');
    }

    public function testDeletingAClientOrAServiceKeepsWhatWasOnlyLinkedToIt(): void
    {
        $this->em->persist($client = (new Client())->setUsername('Gone Co')->setEmail('gone@example.com'));
        $this->em->persist($service = (new Service())->setTitle('Gone service')->setDescription('x'));
        $this->em->persist($meeting = $this->meeting()->setProspect($client)->setService($service));
        $this->em->persist($task = (new Task())->setTitle('Call')->setType('call')->setDueAt(new \DateTimeImmutable('2026-12-24'))->setProspect($client));
        $this->em->flush();

        $this->delete('client', $client->getId());
        $this->assertNull($this->reload(Client::class, $client->getId()));
        $this->assertNull($this->reload(Meeting::class, $meeting->getId())?->getProspect());
        $this->assertNull($this->reload(Task::class, $task->getId())?->getProspect());

        $this->delete('service', $service->getId());
        $this->assertNull($this->reload(Service::class, $service->getId()));
        $this->assertNull($this->reload(Meeting::class, $meeting->getId())?->getService());
    }

    public function testDeletingAUserKeepsWhatTheyCreated(): void
    {
        $this->em->persist($user = (new Admin())->setUsername('leaver')->setEmail('leaver@example.com')->setPassword('x'));
        $this->em->flush();
        $this->em->persist($product = (new Product())->setName('Made by the leaver')->setUnitPrice(10)->setCreatedBy($user)->setModifiedBy($user));
        $this->em->flush();

        $this->em->remove($user);
        $this->em->flush();
        $product = $this->reload(Product::class, $product->getId());
        $this->assertNotNull($product);
        $this->assertNull($product->getCreatedBy());
    }

    private function meeting(): Meeting
    {
        return (new Meeting())->setName('Visitor')->setEmail('visitor@example.com')->setSubject('Meeting');
    }

    private function delete(string $admin, int|string|null $id): void
    {
        $crawler = $this->browser->request('GET', "/admin/$admin/$id/delete");
        $this->assertResponseIsSuccessful();
        $this->browser->submit($crawler->filter('form[method=post]')->last()->form());
        $this->assertResponseRedirects();
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T|null
     */
    private function reload(string $class, int|string|null $id): ?object
    {
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
        $this->em->clear();

        return $this->em->find($class, $id);
    }
}
