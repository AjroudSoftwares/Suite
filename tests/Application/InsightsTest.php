<?php

namespace App\Tests\Application;

use App\Entity\Admin;
use App\Entity\Article;
use DateTime;
use Doctrine\ORM\EntityManagerInterface;
use Gedmo\Translatable\Entity\Translation;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

class InsightsTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
    }

    public function testListArticleAndLanguages(): void
    {
        $article = $this->article('Migrer sans arrêt', '-1 day', ['title' => 'Migrating without downtime', 'summary' => 'How we do it.']);
        $this->article('Brouillon', null);
        $this->article('Programmé', '+1 day');

        $crawler = $this->client->request('GET', '/fr/insights');
        $this->assertResponseIsSuccessful();
        $this->assertCount(1, $crawler->filter('.article-card'), 'drafts and scheduled articles are hidden');
        $this->assertSelectorExists('.site-menu a[href="/fr/insights"]');
        $this->assertSelectorExists('meta[name=robots][content="index, follow"]');

        $url = '/fr/insights/' . $article->getId() . '-migrer-sans-arret';
        $this->client->request('GET', $url);
        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('h1', 'Migrer sans arrêt');
        $this->assertSelectorExists('link[hreflang=en][href$="-migrating-without-downtime"]');
        $this->assertSelectorNotExists('link[hreflang=ar]');
        $this->assertSelectorExists('meta[property="og:type"][content=article]');
        $this->assertStringContainsString('BlogPosting', (string) $this->client->getResponse()->getContent());
        $this->assertTrue($this->client->getResponse()->headers->hasCacheControlDirective('public'));
        $this->assertEmpty($this->client->getResponse()->headers->getCookies());

        $this->client->request('GET', '/en/insights/' . $article->getId() . '-old-title');
        $this->assertResponseRedirects('/en/insights/' . $article->getId() . '-migrating-without-downtime', 301);
        $this->client->request('GET', '/ar/insights/' . $article->getId() . '-x');
        $this->assertResponseStatusCodeSame(404);

        $this->client->request('GET', '/ar/insights');
        $this->assertResponseIsSuccessful();
        $this->assertSelectorNotExists('.article-card');
        $this->assertSelectorNotExists('.site-menu a[href="/ar/insights"]');
        $this->assertSelectorExists('meta[name=robots][content="noindex, follow"]');
    }

    public function testFeedAndSitemap(): void
    {
        $this->article('Un <titre> & plus', '-1 day');

        $this->client->request('GET', '/fr/insights/feed.xml');
        $this->assertResponseIsSuccessful();
        $feed = simplexml_load_string((string) $this->client->getResponse()->getContent());
        $this->assertSame('Un <titre> & plus', (string) $feed->entry->title);

        $this->client->request('GET', '/sitemap.xml');
        $xml = (string) $this->client->getResponse()->getContent();
        $this->assertNotFalse(simplexml_load_string($xml));
        $this->assertStringContainsString('/fr/insights/', $xml);
        $this->assertStringNotContainsString('/en/insights/', $xml);
    }

    public function testDraftsAreNotReachable(): void
    {
        foreach ([null, '+1 day'] as $date) {
            $this->client->request('GET', '/fr/insights/' . $this->article('Brouillon', $date)->getId() . '-brouillon');
            $this->assertResponseStatusCodeSame(404);
        }
    }

    public function testSiteWorksBeforeTheMigration(): void
    {
        $this->em->getConnection()->executeStatement('ALTER TABLE article RENAME TO article_hidden');
        try {
            foreach (['/fr', '/sitemap.xml', '/fr/insights'] as $url) {
                $this->client->request('GET', $url);
                $this->assertResponseIsSuccessful();
            }
        } finally {
            $this->em->getConnection()->executeStatement('ALTER TABLE article_hidden RENAME TO article');
        }
    }

    public function testAdminForm(): void
    {
        $this->client->loginUser($this->em->getRepository(Admin::class)->findOneBy(['username' => 'admin']));
        $article = $this->article('Titre', '-1 day');
        $this->client->request('GET', '/admin/article/' . $article->getId() . '/edit');
        $this->assertResponseIsSuccessful();
    }

    /** @param array<string, string> $english */
    private function article(string $title, ?string $date, array $english = []): Article
    {
        $article = (new Article())
            ->setTitle($title)
            ->setContent('<p>Texte</p>')
            ->setPublishedAt($date === null ? null : new DateTime($date));
        $this->em->persist($article);
        foreach ($english as $field => $value) {
            $this->em->getRepository(Translation::class)->translate($article, $field, 'en', $value);
        }
        $this->em->flush();
        $this->em->clear();

        return $this->em->find(Article::class, $article->getId());
    }
}
