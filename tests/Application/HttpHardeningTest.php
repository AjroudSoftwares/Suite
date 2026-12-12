<?php

namespace App\Tests\Application;

use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;

class HttpHardeningTest extends WebTestCase
{
    public function testSecurityHeadersOnPages(): void
    {
        $client = static::createClient();
        $client->request('GET', '/fr');

        $this->assertResponseIsSuccessful();
        $this->assertResponseHeaderSame('X-Content-Type-Options', 'nosniff');
        $this->assertResponseHeaderSame('X-Frame-Options', 'SAMEORIGIN');
        $this->assertResponseHeaderSame('Referrer-Policy', 'strict-origin-when-cross-origin');
        $this->assertResponseHasHeader('Permissions-Policy');
        $this->assertResponseNotHasHeader('X-Powered-By');
        $this->assertResponseNotHasHeader('Strict-Transport-Security', 'no HSTS over plain HTTP');
    }

    public function testHstsOverHttpsBehindTheAzureFrontEnd(): void
    {
        $client = static::createClient();
        $client->request('GET', '/fr', server: ['HTTP_X_FORWARDED_PROTO' => 'https']);

        $this->assertResponseHeaderSame('Strict-Transport-Security', 'max-age=31536000');
    }

    public function testSecurityHeadersAlsoOnErrorPages(): void
    {
        $client = static::createClient();
        $client->request('GET', '/wp-login.php');

        $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
        $this->assertResponseHeaderSame('X-Content-Type-Options', 'nosniff');
    }

    #[DataProvider('scannerPaths')]
    public function testScanner404sDoNotStartASession(string $path): void
    {
        // debug off, like prod: the custom error template (templates/bundles/TwigBundle) is rendered,
        // instead of Symfony's debug exception page.
        $client = static::createClient(['debug' => false]);
        $client->request('GET', $path);

        $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
        $this->assertEmpty($client->getResponse()->headers->getCookies(), "no cookie for $path");
    }

    public function testErrorPageUsesTheUrlLanguage(): void
    {
        $client = static::createClient(['debug' => false]);
        $client->request('GET', '/ar/no-such-page');

        $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
        $this->assertSelectorTextContains('h1', 'الصفحة غير موجودة');
        $this->assertSelectorExists('html[dir=rtl]');
    }

    public static function scannerPaths(): iterable
    {
        yield ['/.env'];
        yield ['/.git/config'];
        yield ['/wp-login.php'];
        yield ['/CLAUDE.md'];
        yield ['/backup.zip'];
    }

    public function testWwwRedirectsToTheBareDomain(): void
    {
        $client = static::createClient();
        $client->request('GET', '/en/services?x=1', server: [
            'HTTP_HOST' => 'www.ajroudsoftwares.tn',
            'HTTP_X_FORWARDED_PROTO' => 'https',
        ]);

        $this->assertResponseStatusCodeSame(Response::HTTP_MOVED_PERMANENTLY);
        $this->assertResponseRedirects('https://ajroudsoftwares.tn/en/services?x=1');
    }

    public function testBareDomainIsNotRedirected(): void
    {
        $client = static::createClient();
        $client->request('GET', '/en/services', server: ['HTTP_HOST' => 'ajroudsoftwares.tn']);

        $this->assertResponseIsSuccessful();
    }

    public function testLeftoverPhpFilesAreGoneFromPublic(): void
    {
        $php = glob(dirname(__DIR__, 2) . '/public/{,*/,*/*/,*/*/*/}*.php', GLOB_BRACE) ?: [];
        $php = array_map(fn ($f) => str_replace('\\', '/', substr($f, strlen(dirname(__DIR__, 2)) + 1)), $php);
        $php = array_values(array_filter($php, fn ($f) => !str_starts_with($f, 'public/bundles/')));

        $this->assertSame(['public/index.php'], $php, 'only the front controller may live in public/');
    }
}
