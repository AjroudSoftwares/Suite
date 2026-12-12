<?php

namespace App\Tests\Application;

use App\Entity\StickyFlash;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;

/** Public pages must stay identical for every visitor: no session, no cookie, cacheable. */
class PublicCacheTest extends WebTestCase
{
    #[DataProvider('cacheablePages')]
    public function testPublicPagesAreCacheableAndSessionLess(string $url): void
    {
        $client = static::createClient();
        $client->request('GET', $url);

        $this->assertResponseIsSuccessful();
        $response = $client->getResponse();
        $this->assertEmpty($response->headers->getCookies(), "no cookie on $url");
        $this->assertTrue($response->headers->hasCacheControlDirective('public'), "public on $url");
        $this->assertSame('600', (string) $response->headers->getCacheControlDirective('s-maxage'));
        $this->assertNotEmpty($response->getEtag());
    }

    public static function cacheablePages(): iterable
    {
        foreach (['/fr', '/en/services', '/ar/contact', '/en/meeting/1', '/fr/aboutus', '/fr/terms'] as $url) {
            yield $url => [$url];
        }
    }

    public function testMySpaceDependsOnTheUserSoItIsNotShared(): void
    {
        $client = static::createClient();
        $client->request('GET', '/fr/myspace');

        $this->assertResponseIsSuccessful();
        $this->assertFalse($client->getResponse()->headers->hasCacheControlDirective('public'));
        $this->assertEmpty($client->getResponse()->headers->getCookies());
    }

    public function testQueryStringsAndFormResponsesAreNotCached(): void
    {
        $client = static::createClient();
        $client->request('GET', '/fr?x=1');
        $this->assertFalse($client->getResponse()->headers->hasCacheControlDirective('public'));

        $client->request('POST', '/fr/contact', ['contact' => ['name' => 'x']]);
        $this->assertFalse($client->getResponse()->headers->hasCacheControlDirective('public'));
    }

    public function testContactFormRejectsOtherOrigins(): void
    {
        $client = static::createClient();
        $client->request('POST', '/en/contact', ['contact' => [
            'name' => 'x', 'email' => 'x@example.com', 'subject' => 'x', 'message' => 'x', '_token' => 'csrf-token',
        ]], server: ['HTTP_ORIGIN' => 'https://evil.example']);

        $this->assertSelectorNotExists('.alert-danger.alert-dismissible', 'the Turnstile check must not even be reached');
        $this->assertStringContainsString('CSRF', (string) $client->getResponse()->getContent());
    }

    public function testStickyFlashesAreRenderedForTheBrowserToShow(): void
    {
        $client = static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->persist((new StickyFlash())->setLabel('info')->setHeader('Hello there')->setContent('x')->setDisabled(false));
        $em->flush();
        $client->request('GET', '/fr');

        $this->assertSelectorTextContains('[data-sticky-flash][hidden]', 'Hello there');
    }

    #[DataProvider('redirects')]
    public function testOldAndUnprefixedUrls(string $from, string $to, int $status): void
    {
        $client = static::createClient();
        $client->request('GET', $from, server: ['HTTP_ACCEPT_LANGUAGE' => 'ar,en;q=0.5']);

        $this->assertResponseRedirects($to, $status);
    }

    public static function redirects(): iterable
    {
        yield ['/', '/ar', Response::HTTP_FOUND];
        yield ['/?utm_source=x', '/ar?utm_source=x', Response::HTTP_FOUND];
        yield ['/services', '/ar/services', Response::HTTP_FOUND];
        yield ['/services/en', '/en/services', Response::HTTP_MOVED_PERMANENTLY];
        yield ['/contact/fr?switch_locale=1', '/fr/contact', Response::HTTP_MOVED_PERMANENTLY];
        yield ['/meeting/1/en', '/en/meeting/1', Response::HTTP_MOVED_PERMANENTLY];
        yield ['/myspace/admin/fr', '/fr/myspace', Response::HTTP_MOVED_PERMANENTLY];
        yield ['/meteo/privacy/en', '/en/meteo/privacy', Response::HTTP_MOVED_PERMANENTLY];
    }
}
