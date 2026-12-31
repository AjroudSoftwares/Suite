<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Entity\Admin;
use App\Entity\Deal;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/** Pipeline board: deals in their stage column with totals, moved one stage with a click. */
class PipelineTest extends WebTestCase
{
    public function testBoardAndMove(): void
    {
        $client = static::createClient();
        $client->disableReboot();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $client->loginUser($em->getRepository(Admin::class)->findOneBy(['username' => 'admin']));
        $em->persist($deal = (new Deal())->setTitle('Board deal')->setStage('qualified')->setAmount(10000)->setProbability(40));
        $em->persist((new Deal())->setTitle('Old loss')->setStage('lost'));
        $em->flush();
        $em->getConnection()->executeStatement("UPDATE deal SET closed_at = '2020-01-01' WHERE title = 'Old loss'");

        $crawler = $client->request('GET', '/admin/pipeline');
        $this->assertResponseIsSuccessful();
        $column = $crawler->filter('section[aria-labelledby="stage-qualified"]');
        $this->assertStringContainsString('Board deal', $column->text());
        $this->assertStringContainsString('10 000 TND', $column->text());
        $this->assertStringContainsString('4 000', $column->text(), 'weighted');
        $this->assertStringNotContainsString('Old loss', $crawler->filter('main')->text(), 'closed more than 90 days ago');

        $client->submit($crawler->filter('#deal-' . $deal->getId() . ' form')->last()->form());
        $this->assertResponseRedirects('/admin/pipeline#deal-' . $deal->getId());
        $this->assertSame('proposal', $em->find(Deal::class, $deal->getId())?->getStage());

        $client->request('POST', '/admin/pipeline/' . $deal->getId() . '/move', ['stage' => 'won', '_token' => 'forged']);
        $this->assertSame('proposal', $em->find(Deal::class, $deal->getId())?->getStage(), 'no move without the token');
    }

    /** Our own pages follow the language chosen in the admin, from their own switch or from a list's. */
    public function testOwnPagesFollowTheChosenLanguage(): void
    {
        $client = static::createClient();
        $client->loginUser(static::getContainer()->get(EntityManagerInterface::class)->getRepository(Admin::class)->findOneBy(['username' => 'admin']));
        $client->request('GET', '/admin/pipeline');
        $this->assertSelectorExists('html[lang=fr]');
        $client->request('GET', '/admin/pipeline?_locale=ar');
        $this->assertSelectorExists('html[lang=ar][dir=rtl]');
        $client->request('GET', '/admin/deal?_locale=en');
        $client->request('GET', '/admin/pipeline');
        $this->assertSelectorExists('html[lang=en]');
    }
}
