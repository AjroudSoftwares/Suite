<?php

namespace App\Tests\Application;

use App\Entity\Admin;
use App\Entity\Invoice;
use App\Entity\Meeting;
use App\Entity\Prospect;
use App\Entity\Service;
use DateTime;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use ReflectionProperty;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;

class AdminCrudTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->client->disableReboot();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
        $this->client->loginUser($this->em->getRepository(Admin::class)->findOneBy(['username' => 'admin']));
    }

    public function testAuthorIsRecorded(): void
    {
        $this->em->persist($prospect = (new Prospect())->setUsername('ACME'));
        $this->em->flush();

        $crawler = $this->client->request('GET', '/admin/prospect/' . $prospect->getId() . '/edit');
        $this->assertResponseIsSuccessful();
        $this->save($crawler, ['username' => 'ACME Ltd', 'email' => 'a@example.com']);

        $this->em->clear();
        $prospect = $this->em->find(Prospect::class, $prospect->getId());
        $this->assertSame('ACME Ltd', $prospect->getUsername());
        $this->assertSame('admin', $prospect->getModifiedBy()?->getUserIdentifier());
    }

    public function testMeetingWithDatesAndNotesCanBeSavedTwice(): void
    {
        $meeting = new Meeting();
        $meeting->setName('Jane')->setEmail('jane@example.com')->setSubject('Call');
        $meeting->setDates([new DateTimeImmutable('2026-12-01 10:30')]);
        $this->em->persist($meeting);
        $this->em->flush();

        foreach (["first\nsecond", 'third'] as $notes) {
            $crawler = $this->client->request('GET', '/admin/meeting/' . $meeting->getId() . '/edit');
            $this->assertResponseIsSuccessful();
            $this->save($crawler, ['notes' => $notes]);
        }

        $this->em->clear();
        $meeting = $this->em->find(Meeting::class, $meeting->getId());
        $this->assertSame('third', $meeting->getNotes());
        $this->assertSame('01/12/2026 10:30', $meeting->getDatesText(), 'kept by the edit');
    }

    public function testMeetingReadsDatesSavedByOlderVersions(): void
    {
        $meeting = new Meeting();
        (new ReflectionProperty(Meeting::class, 'dates'))->setValue($meeting, [
            ['date' => '2026-12-01 10:30:00.000000', 'timezone_type' => 3, 'timezone' => 'UTC'],
            'not a date',
            '',
        ]);

        $this->assertSame('01/12/2026 10:30', $meeting->getDatesText());
    }

    public function testInvoicePage(): void
    {
        $service = (new Service())->setTitle('Cloud')->setDescription('<p>Very long text</p>');
        $invoice = new Invoice();
        $invoice->setAmount(1000.10)->setTva(0.19)->setDevise('EUR')->addService($service);
        $invoice->setDueDate(new DateTime('2026-12-31'));
        $this->em->persist($service);
        $this->em->persist($invoice);
        $this->em->flush();

        $this->client->request('GET', '/admin/documents/' . $invoice->getId()->toRfc4122());

        $this->assertResponseIsSuccessful();
        $text = preg_replace('/\s+/u', ' ', $this->client->getCrawler()->filter('.invoice-table')->text());
        $this->assertStringContainsString('19', $text);
        $this->assertMatchesRegularExpression('/1.?190[.,]12/u', $text, 'total, rounded');
        $this->assertStringContainsString('Cloud', $text);
        $this->assertStringNotContainsString('Very long text', $text);
    }

    public function testRestrictedToAdministrators(): void
    {
        $user = (new Admin())->setUsername('podcaster')->setPassword('x')->setRoles(['ROLE_PODCAST_USER']);
        $this->em->persist($user);
        $this->em->flush();
        $this->client->loginUser($user);

        foreach (['/admin/settings/files', '/admin/notifications', '/admin/service', '/admin/user'] as $url) {
            $this->client->request('GET', $url);
            $this->assertResponseStatusCodeSame(403, $url);
        }
        $this->client->request('GET', '/admin/');
        $this->assertResponseRedirects('/admin/feed-category', message: 'RSS readers land on their feeds');
        $this->client->followRedirect();
        $this->assertResponseIsSuccessful();
        $this->assertSelectorNotExists('.admin-nav-link[href="/admin/"]');
    }

    /** @param array<string, string> $values */
    private function save(Crawler $crawler, array $values): void
    {
        $form = $crawler->filter('button[name="_action"][value="continue"]')->form();
        foreach ($form->all() as $name => $field) {
            foreach ($values as $key => $value) {
                if (str_ends_with($name, "[$key]")) {
                    $field->setValue($value);
                }
            }
        }
        $this->client->submit($form);
        $this->assertResponseRedirects();
    }
}
