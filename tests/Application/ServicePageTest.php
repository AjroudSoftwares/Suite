<?php

namespace App\Tests\Application;

use App\Entity\Service;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;

class ServicePageTest extends WebTestCase
{
    public function testThinPageIsShownButNotIndexed(): void
    {
        $client = static::createClient();
        $crawler = $client->request('GET', '/fr/services');
        $crawler = $client->click($crawler->filter('.service-item h3 a')->first()->link());

        $this->assertResponseIsSuccessful();
        $this->assertCount(1, $crawler->filter('h1'));
        $this->assertSame('noindex, follow', $crawler->filter('meta[name="robots"]')->attr('content'));
    }

    public function testFullPageIsIndexedWithTranslatedSlugs(): void
    {
        $client = static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $service = (new Service())->setTitle('Intégration IA')->setDescription('<p>' . str_repeat('Contenu utile. ', 30) . '</p>')->setDisabled(false);
        $em->persist($service);
        $em->flush();
        $service->setTranslatableLocale('en');
        $service->setTitle('AI Integration');
        $em->flush();
        $id = $service->getId();
        $em->clear();

        $crawler = $client->request('GET', "/fr/services/$id-integration-ia");
        $this->assertResponseIsSuccessful();
        $this->assertSame('index, follow', $crawler->filter('meta[name="robots"]')->attr('content'));
        $this->assertSame("http://localhost/en/services/$id-ai-integration", $crawler->filter('link[hreflang="en"]')->attr('href'));

        $client->request('GET', '/sitemap.xml');
        $this->assertStringContainsString("/fr/services/$id-integration-ia<", (string) $client->getResponse()->getContent());

        $client->request('GET', "/fr/services/$id-old-title");
        $this->assertResponseRedirects("/fr/services/$id-integration-ia", Response::HTTP_MOVED_PERMANENTLY);
    }
}
