<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Api\ContentResources;
use App\Entity\Admin;
use App\Entity\Deal;
use App\Service\Crm\DealStages;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/** Paramètres → Deal stages, and everything that follows them: board, form, weighted amount, data API. */
class DealStagesTest extends WebTestCase
{
    public function testOwnStages(): void
    {
        $client = static::createClient();
        $client->disableReboot();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $stages = static::getContainer()->get(DealStages::class);
        $client->loginUser($em->getRepository(Admin::class)->findOneBy(['username' => 'admin']));
        $this->assertSame(Deal::STAGES, $stages->codes(), 'The usual ones until some are saved.');
        $em->persist($deal = (new Deal())->setTitle('Fit-out')->setStage('proposal')->setAmount(1000));
        $em->flush();
        $this->assertSame(500.0, $deal->getWeightedAmount());

        // Rename and reweigh one, add one before it, delete an unused one.
        $form = $client->request('GET', '/admin/settings/stages')->selectButton('Enregistrer')->form();
        $form['stages[1][delete]']->tick();
        $form['stages[2][label]'] = 'Devis remis';
        $form['stages[2][probability]'] = '60';
        $form['stages[4][label]'] = 'Visite du site';
        $form['stages[4][position]'] = '2';
        $client->submit($form);
        $this->assertResponseRedirects('/admin/settings/stages');
        $this->assertSame(['lead', 'visite_du_site', 'proposal', 'negotiation', 'won', 'lost'], $stages->codes());

        $em->clear();
        $deal = $em->getRepository(Deal::class)->findOneBy(['title' => 'Fit-out']);
        $this->assertSame(600.0, $deal?->getWeightedAmount());
        $client->request('GET', '/admin/pipeline');
        $this->assertSelectorTextContains('#stage-visite_du_site', 'Visite du site');
        $this->assertSelectorTextContains('#stage-lead', 'Piste');
        $client->request('GET', '/admin/deal/new');
        $this->assertSelectorTextContains('select[name$="[stage]"]', 'Devis remis');

        $this->assertCount(0, static::getContainer()->get(ValidatorInterface::class)->validate((new Deal())->setTitle('x')->setStage('visite_du_site')));
        $this->assertCount(1, static::getContainer()->get(ValidatorInterface::class)->validate((new Deal())->setTitle('x')->setStage('qualified')));
        $this->assertContains('visite_du_site', static::getContainer()->get(ContentResources::class)->all()['deal']['fields']['stage']['choices'] ?? []);
        $this->assertSame(['proposal', 'won'], [$stages->closest('proposal'), $stages->closest('won')]);
        $this->assertSame('lead', $stages->closest('qualified'), 'What a connector sends lands at the nearest stage.');
    }

    public function testAStageInUseIsKept(): void
    {
        static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $stages = static::getContainer()->get(DealStages::class);
        $em->persist((new Deal())->setTitle('Here')->setStage('negotiation'));
        $em->flush();
        $this->assertSame('admin.deal_stage.error_used', $stages->save([['code' => 'lead', 'label' => 'Lead', 'probability' => 10]]));
        $this->assertSame('admin.deal_stage.error_count', $stages->save([]));
        $this->assertSame('admin.deal_stage.error_names', $stages->save([['code' => 'negotiation', 'label' => 'A', 'probability' => 10], ['code' => '', 'label' => 'a', 'probability' => 10]]));
        $this->assertSame(Deal::STAGES, $stages->codes());
    }
}
