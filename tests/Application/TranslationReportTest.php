<?php

namespace App\Tests\Application;

use App\Entity\Admin;
use App\Entity\Button;
use App\Entity\Service;
use App\Entity\StickyFlash;
use Doctrine\ORM\EntityManagerInterface;
use Gedmo\Translatable\Entity\Translation;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

class TranslationReportTest extends WebTestCase
{
    public function testListsMissingLanguages(): void
    {
        $client = static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);

        $service = (new Service())->setTitle('Audit de code')->setDescription('Texte');
        $em->persist($service);
        $translations = $em->getRepository(Translation::class);
        $translations->translate($service, 'title', 'en', 'Code audit')
            ->translate($service, 'description', 'en', 'Text')
            ->translate($service, 'title', 'ar', 'تدقيق');
        $flash = (new StickyFlash())->setHeader('Annonce');
        $flash->addButton((new Button())->setLabel('Rejoignez-nous'));
        $em->persist($flash);
        $em->flush();
        $em->clear();

        $client->loginUser($em->getRepository(Admin::class)->findOneBy(['username' => 'admin']));
        $crawler = $client->request('GET', '/admin/translations');
        $this->assertResponseIsSuccessful();

        $row = $crawler->filter('tr')->reduce(fn($tr) => str_contains($tr->text(), 'Audit de code'));
        $this->assertCount(1, $row);
        $this->assertStringContainsString('AR description', preg_replace('/\s+/', ' ', $row->text()));
        $this->assertStringNotContainsString('EN', $row->text());
        $this->assertSame('/admin/service/' . $service->getId() . '/edit', $row->filter('a')->attr('href'));

        $button = $crawler->filter('tr')->reduce(fn($tr) => str_contains($tr->text(), 'Rejoignez-nous'));
        $client->request('GET', $button->filter('a')->attr('href'));
        $this->assertResponseIsSuccessful();
    }

    public function testAdminOnly(): void
    {
        $client = static::createClient();
        $client->request('GET', '/admin/translations');
        $this->assertResponseRedirects();
    }
}
