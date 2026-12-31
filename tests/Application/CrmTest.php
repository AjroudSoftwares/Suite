<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Entity\Admin;
use App\Entity\Client;
use App\Entity\Contact;
use App\Entity\ContactPerson;
use App\Entity\Deal;
use App\Entity\Invoice;
use App\Entity\Note;
use App\Entity\Prospect;
use App\Entity\Task;
use App\Service\Crm\Duplicates;
use App\Service\Crm\LeadConverter;
use App\Service\Crm\SalesPerformance;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/** Sleeping and lost deals, sales performance, and clients entered twice merged into one. */
class CrmTest extends WebTestCase
{
    private KernelBrowser $browser;
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        $this->browser = static::createClient();
        $this->browser->disableReboot();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
        $this->browser->loginUser($this->em->getRepository(Admin::class)->findOneBy(['username' => 'admin']));
    }

    public function testStageDatesAndLostReason(): void
    {
        $deal = (new Deal())->setTitle('Site')->setStage('lead');
        $this->assertNull($deal->getStageChangedAt(), 'created at its first stage');
        $deal->setLostReason('price');
        $this->assertNull($deal->getLostReason(), 'not lost');
        $deal->setStage('lost');
        $this->assertSame('price', $deal->getLostReason());
        $this->assertNotNull($deal->getStageChangedAt());
        $this->assertFalse($deal->isStale(new \DateTimeImmutable('+90 days')), 'closed');
        $deal->setStage('proposal');
        $this->assertFalse($deal->isStale(new \DateTimeImmutable('+29 days')));
        $this->assertTrue($deal->isStale(new \DateTimeImmutable('+31 days')));
        $this->assertFalse($deal->setExpectedClose(new \DateTimeImmutable('today'))->isLate());
        $this->assertTrue($deal->setExpectedClose(new \DateTimeImmutable('yesterday'))->isLate());
    }

    public function testBoardShowsSleepingAndUnexplainedDeals(): void
    {
        $this->em->persist($asleep = (new Deal())->setTitle('Asleep')->setStage('proposal'));
        $this->em->persist($lost = (new Deal())->setTitle('Gone')->setStage('lost'));
        $this->em->persist($explained = (new Deal())->setTitle('Explained')->setStage('lost')->setLostReason('budget'));
        $this->em->flush();
        $this->em->getConnection()->executeStatement('UPDATE deal SET stage_changed_at = ? WHERE id = ?', [(new \DateTimeImmutable('-40 days'))->format('Y-m-d H:i:s'), $asleep->getId()]);
        $this->em->clear();
        $crawler = $this->browser->request('GET', '/admin/pipeline');
        $this->assertStringContainsString('40 j sans avancer', $crawler->filter('#deal-' . $asleep->getId())->text());
        $this->assertCount(1, $crawler->filter('#deal-' . $lost->getId())->selectLink('Indiquer pourquoi'));
        $this->assertStringContainsString('Pas de budget', $crawler->filter('#deal-' . $explained->getId())->text());
    }

    public function testPerformance(): void
    {
        $this->em->persist($web = (new Client())->setUsername('Web client')->setSource('Website'));
        $this->em->persist($fair = (new Prospect())->setUsername('Fair prospect')->setSource('trade fair'));
        $deal = fn (string $stage, float $amount, ?Client $client = null, ?string $close = null): Deal => (new Deal())->setTitle('D')->setStage($stage)->setAmount($amount)->setCurrency('TND')->setProspect($client)->setExpectedClose($close !== null ? new \DateTimeImmutable($close) : null);
        $this->em->persist($deal('won', 1000, $web));
        $this->em->persist($deal('won', 500, $web));
        $this->em->persist($deal('lost', 700, $web)->setLostReason('price'));
        $this->em->persist($deal('lost', 900)->setProspect($fair));
        $this->em->persist($deal('proposal', 2000, $web, 'today'));
        $this->em->persist($deal('proposal', 100, $web, '-1 day'));
        $this->em->persist($deal('lead', 300));
        $this->em->flush();

        $performance = static::getContainer()->get(SalesPerformance::class);
        $closed = $performance->closed(new \DateTimeImmutable('first day of january'), new \DateTimeImmutable('tomorrow'));
        $this->assertSame([2, 2, 50.0, 0.0], [$closed['won'], $closed['lost'], $closed['rate'], $closed['days']]);
        $this->assertSame(['TND' => 1500.0], $closed['amounts']);
        $this->assertSame(1, $closed['reasons']['price']);
        $this->assertSame(1, $closed['reasons']['']);
        $this->assertSame(['name' => 'website', 'won' => 2, 'lost' => 1, 'rate' => 66.7, 'amounts' => ['TND' => 1500.0]], $closed['sources'][0]);
        $forecast = array_column($performance->forecast(), null, 'month');
        $this->assertSame(['TND' => ['amount' => 2000.0, 'weighted' => 1000.0]], $forecast[date('Y-m')]['amounts']);
        $this->assertSame(1, $forecast['late']['deals']);
        $this->assertSame(1, $forecast['']['deals']);
        $this->assertCount(SalesPerformance::MONTHS + 2, $forecast);

        $crawler = $this->browser->request('GET', '/admin/pipeline/performance');
        $this->assertResponseIsSuccessful();
        $this->assertStringContainsString('website', $crawler->filter('main')->text());
        $this->assertStringContainsString('trade fair', $crawler->filter('main')->text());
    }

    public function testMergeMovesEverything(): void
    {
        $this->em->persist($client = (new Client())->setUsername('Olive Labs SARL')->setEmail('hello@olive.example')->setCustomFields(['sector' => 'food']));
        $this->em->persist($prospect = (new Prospect())->setUsername('olive labs')->setEmail('other@olive.example')->setPhone('+216 71 123 456')->setDescription('Met at the fair')->setCustomFields(['sector' => 'x', 'size' => '12']));
        $this->em->persist((new Prospect())->setUsername('Unrelated'));
        $prospect->addPerson((new ContactPerson())->setName('Nadia'));
        $this->em->persist($invoice = (new Invoice())->setProspect($prospect)->setAmount(10));
        $this->em->persist($deal = (new Deal())->setTitle('Deal')->setProspect($prospect));
        $this->em->persist($task = (new Task())->setTitle('Call')->setProspect($prospect));
        $this->em->flush();
        $this->em->persist($note = (new Note())->setRecordType('prospect')->setRecordId((string) $prospect->getId())->setText('Prefers email'));
        $this->em->flush();
        [$clientId, $prospectId] = [$client->getId(), $prospect->getId()];
        $ids = [$invoice->getId(), $deal->getId(), $task->getId(), $note->getId()];

        $crawler = $this->browser->request('GET', '/admin/duplicates');
        $this->assertResponseIsSuccessful();
        $card = $crawler->filter('form[action$="/admin/duplicates/merge"]');
        $this->assertCount(1, $card);
        $this->assertStringContainsString('Même nom', $card->text());
        $this->assertStringNotContainsString('Unrelated', $crawler->filter('main')->text());
        $form = $card->form();
        $this->assertSame((string) $clientId, $form['keep']->getValue(), 'a client is kept rather than a prospect');
        $this->browser->submit($form);
        $this->assertResponseRedirects('/admin/duplicates', message: 'the same name alone: nothing is ticked in advance');
        $this->browser->request('POST', '/admin/duplicates/merge', ['keep' => $clientId, 'merge' => [$prospectId], '_token' => 'forged']);
        $this->assertResponseStatusCodeSame(403);
        $this->browser->request('POST', '/admin/duplicates/merge', ['keep' => $clientId, 'merge' => [$clientId, $prospectId], '_token' => $form['_token']->getValue()]);
        $this->assertResponseRedirects('/admin/client/' . $clientId);

        $this->em->clear();
        $this->assertNull($this->em->find(Prospect::class, $prospectId));
        $kept = $this->em->find(Client::class, $clientId);
        $this->assertSame(['hello@olive.example', '+216 71 123 456', 'Met at the fair'], [$kept?->getEmail(), $kept?->getPhone(), $kept?->getDescription()]);
        $this->assertEquals(['sector' => 'food', 'size' => '12'], $kept?->getCustomFields());
        $this->assertCount(1, $kept->getPeople());
        $this->assertSame($clientId, $this->em->find(Invoice::class, $ids[0])?->getProspect()?->getId());
        $this->assertSame($clientId, $this->em->find(Deal::class, $ids[1])?->getProspect()?->getId());
        $this->assertSame($clientId, $this->em->find(Task::class, $ids[2])?->getProspect()?->getId());
        $note = $this->em->find(Note::class, $ids[3]);
        $this->assertSame(['client', (string) $clientId], [$note?->getRecordType(), $note?->getRecordId()]);
    }

    /** Keeping the prospect when the other is a client: it becomes a client, its notes follow. */
    public function testAProspectThatReceivesAClientBecomesOne(): void
    {
        $this->em->persist($prospect = (new Prospect())->setUsername('A')->setPhone('71 123 456'));
        $this->em->persist($client = (new Client())->setUsername('B')->setPhone('+21671123456'));
        $this->em->flush();
        $id = $prospect->getId();
        $this->em->persist($note = (new Note())->setRecordType('prospect')->setRecordId((string) $id)->setText('x'));
        $this->em->flush();
        $noteId = $note->getId();
        $duplicates = static::getContainer()->get(Duplicates::class);
        $groups = $duplicates->groups();
        $this->assertSame([['phone']], array_column($groups, 'reasons'));
        $kept = $duplicates->merge($prospect, $client);
        $this->assertInstanceOf(Client::class, $kept);
        $this->assertSame($id, $kept->getId());
        $this->assertSame('client', $this->em->find(Note::class, $noteId)?->getRecordType());
    }

    public function testARequestTellsItsSource(): void
    {
        $contact = (new Contact())->setName('N')->setEmail('n@example.com')->setSubject('s')->setMessage('m')->setAttribution(['source' => 'google']);
        $this->em->persist($contact);
        $this->em->flush();
        $this->assertSame('google', static::getContainer()->get(LeadConverter::class)->toProspect($contact)->getSource());
        $this->assertSame('https://www.example.com', (new Client())->setWebsite(' www.example.com ')->getWebsite());
    }
}
