<?php

namespace App\Tests\Application;

use PHPUnit\Framework\Attributes\DataProvider;
use App\Module\Modules;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Contracts\Translation\TranslatorInterface;

class SeoTest extends WebTestCase
{
    public function testSitemapListsAbsoluteUrlsForEveryLocale(): void
    {
        $client = static::createClient();
        $client->request('GET', '/sitemap.xml');

        $this->assertResponseIsSuccessful();
        $this->assertResponseHeaderSame('Content-Type', 'application/xml; charset=UTF-8');

        $xml = new \SimpleXMLElement((string) $client->getResponse()->getContent());
        $xml->registerXPathNamespace('s', 'http://www.sitemaps.org/schemas/sitemap/0.9');
        $xml->registerXPathNamespace('xhtml', 'http://www.w3.org/1999/xhtml');

        $locs = array_map('strval', $xml->xpath('//s:url/s:loc'));
        $modules = static::getContainer()->get(Modules::class);
        // home, about, contact, terms; our Suite page and app with its privacy policy (products), services page (website)
        $pages = 4 + ($modules->has('products') ? 3 : 0) + ($modules->has('website') ? 1 : 0);
        $this->assertCount($pages * 3, $locs, 'pages x 3 locales');
        foreach ($locs as $loc) {
            $this->assertMatchesRegularExpression('#^https?://[^/]+/#', $loc, 'sitemap URLs must be absolute');
        }
        $this->assertContains('http://localhost/ar/contact', $locs);
        $this->assertCount($pages * 3 * 4, $xml->xpath('//xhtml:link'), 'fr/en/ar + x-default alternates per URL');
    }

    public function testCatchAllSitemapRoutesAreGone(): void
    {
        $client = static::createClient();
        $client->request('GET', '/some/path/sitemap.xml');
        $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);

        $client->request('GET', '/wlwmanifest.xml');
        $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
    }

    public function testHeadHasCanonicalAndLanguageAlternates(): void
    {
        $client = static::createClient();
        $crawler = $client->request('GET', '/en/contact');

        $this->assertResponseIsSuccessful();
        $this->assertSame('http://localhost/en/contact', $crawler->filter('link[rel="canonical"]')->attr('href'));
        $hreflangs = $crawler->filter('link[rel="alternate"][hreflang]')->each(fn ($n) => $n->attr('hreflang') . '=' . $n->attr('href'));
        $this->assertSame([
            'fr=http://localhost/fr/contact',
            'en=http://localhost/en/contact',
            'ar=http://localhost/ar/contact',
            'x-default=http://localhost/fr/contact',
        ], $hreflangs);
        $this->assertSame('http://localhost/en/contact', $crawler->filter('meta[property="og:url"]')->attr('content'));
    }

    public function testUrlsAreHttpsBehindTheAzureFrontEnd(): void
    {
        $client = static::createClient();
        // The test client connects from 127.0.0.1, which is a trusted proxy (TRUSTED_PROXIES).
        $crawler = $client->request('GET', '/en/contact', server: [
            'HTTP_HOST' => 'ajroudsoftwares.tn',
            'HTTP_X_FORWARDED_PROTO' => 'https',
            'HTTP_X_FORWARDED_FOR' => '203.0.113.7',
        ]);

        $this->assertSame('https://ajroudsoftwares.tn/en/contact', $crawler->filter('link[rel="canonical"]')->attr('href'));
        $this->assertSame('203.0.113.7', $client->getRequest()->getClientIp());
    }

    #[DataProvider('indexablePages')]
    public function testIndexablePagesHaveOneH1AndTheirOwnTitle(string $url, string $titleKey): void
    {
        $client = static::createClient();
        $crawler = $client->request('GET', $url);
        $expectedTitle = static::getContainer()->get(TranslatorInterface::class)->trans($titleKey, [], 'messages', explode('/', $url)[1]);

        $this->assertResponseIsSuccessful();
        $this->assertCount(1, $crawler->filter('h1'), "exactly one <h1> on $url");
        $this->assertSame($expectedTitle, $crawler->filter('title')->text());
        $this->assertNotEmpty($crawler->filter('meta[name="description"]')->attr('content'));
        $this->assertSame('index, follow', $crawler->filter('meta[name="robots"]')->attr('content'));
    }

    public static function indexablePages(): iterable
    {
        yield 'home' => ['/en', 'seo.home.title'];
        yield 'contact' => ['/en/contact', 'seo.contact.title'];
        yield 'about' => ['/en/aboutus', 'seo.about.title'];
        yield 'terms' => ['/fr/terms', 'seo.terms.title'];
    }

    public function testUtilityPagesAreNoindex(): void
    {
        $client = static::createClient();

        $crawler = $client->request('GET', '/en/login');
        $this->assertSame('noindex, nofollow', $crawler->filter('meta[name="robots"]')->attr('content'));
    }

    public function testImagesHaveAltText(): void
    {
        $client = static::createClient();
        $crawler = $client->request('GET', '/en');

        /** @var \DOMElement $img */
        foreach ($crawler->filter('img') as $img) {
            $alt = trim((string) $img->getAttribute('alt'));
            $this->assertTrue($img->hasAttribute('alt'), 'img without alt: ' . $img->getAttribute('src'));
            if ($img->getAttribute('aria-hidden') !== 'true') { // decorative images (next to their text) have alt=""
                $this->assertNotSame('', $alt, 'img without alt text: ' . $img->getAttribute('src'));
            }
            $this->assertNotContains($alt, ['Image', 'Icon'], 'generic alt on ' . $img->getAttribute('src'));
        }
    }
}
