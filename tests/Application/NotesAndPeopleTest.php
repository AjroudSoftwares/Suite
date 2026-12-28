<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Entity\Admin;
use App\Entity\Client;
use App\Entity\ContactPerson;
use App\Entity\Note;
use App\Entity\Prospect;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/** Notes on any record's page, and the people to talk to at a client. */
class NotesAndPeopleTest extends WebTestCase
{
    private KernelBrowser $browser;
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        $this->browser = static::createClient();
        $this->browser->disableReboot();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
    }

    public function testNotesAreWrittenReadAndGoWithTheirRecord(): void
    {
        $this->em->persist($client = (new Client())->setUsername('Olive Labs'));
        $this->em->flush();
        $this->as('ROLE_SALES');
        $page = '/admin/client/' . $client->getId() . '?_locale=en';

        $form = $this->browser->request('GET', $page)->filter('#notes form')->form();
        $this->browser->submit($form, ['text' => "Called Amel.\nWants the second site in March."]);
        $this->assertResponseRedirects($page . '#notes');
        $crawler = $this->browser->request('GET', $page);
        $this->assertStringContainsString('Wants the second site in March.', $crawler->filter('#notes')->text());
        $this->assertCount(1, $crawler->filter('#notes li form'), 'its author may delete it');

        foreach (['//evil.example', '/\\evil.example', "/\t/evil.example", 'https://evil.example'] as $back) {
            $this->browser->submit($form, ['text' => '', 'back' => $back]);
            $this->assertResponseRedirects('/admin', message: 'never to another site');
        }

        $this->as('ROLE_ACCOUNTANT', 'accountant');
        $this->em->persist($prospect = (new Prospect())->setUsername('Lead'));
        $this->em->flush();
        $this->em->persist((new Note())->setRecordType('prospect')->setRecordId((string) $prospect->getId())->setText('x'));
        $this->em->flush();
        $notes = $this->browser->request('GET', '/admin/prospect/' . $prospect->getId())->filter('#notes');
        $this->assertCount(0, $notes->filter('form'), 'an accountant only looks at prospects');
        $this->browser->request('POST', '/admin/notes/prospect/' . $prospect->getId(), ['_token' => 'x', 'text' => 'y']);
        $this->assertResponseStatusCodeSame(403);

        $id = (string) $client->getId();
        $this->em->remove($this->em->find(Client::class, $id));
        $this->em->flush();
        $this->assertSame([], $this->em->getRepository(Note::class)->findBy(['recordType' => 'client', 'recordId' => $id]));
    }

    public function testDocumentsGoToTheMainPersonWhenTheClientHasNoEmail(): void
    {
        $client = (new Client())->setUsername('Olive Labs');
        $client->addPerson((new ContactPerson())->setName('Amel')->setRole('Manager'));
        $client->addPerson((new ContactPerson())->setName('Sami')->setRole('Accounts')->setEmail('sami@example.com')->setMain(true));
        $this->em->persist($client);
        $this->em->flush();
        $this->em->refresh($client);
        $this->assertSame('sami@example.com', $client->getRecipient());
        $client->setEmail('office@example.com');
        $this->assertSame('office@example.com', $client->getRecipient());

        $this->as('ROLE_ADMIN', 'boss');
        $crawler = $this->browser->request('GET', '/admin/client/' . $client->getId() . '?_locale=en');
        $this->assertResponseIsSuccessful();
        $this->assertStringContainsString('Sami', $crawler->filter('main, .admin-content')->text());
    }

    private function as(string $role, string $name = 'sales'): void
    {
        $admin = $this->em->getRepository(Admin::class)->findOneBy(['username' => 'admin']);
        \assert($admin instanceof Admin);
        $this->em->persist($user = (new Admin())->setUsername($name)->setEmail($name . '@example.com')->setPassword((string) $admin->getPassword())->setRoles([$role]));
        $this->em->flush();
        $this->browser->loginUser($user);
    }
}
