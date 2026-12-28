<?php

namespace App\Tests\Application;

use App\Form\ContactType;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;

/**
 * Guards what the public site exposes: no personal contact details, no file sharing, no debug routes.
 */
class PublicSurfaceTest extends WebTestCase
{
    #[DataProvider('publicPages')]
    public function testPagesDoNotExposeContactDetails(string $url): void
    {
        $client = static::createClient();
        $client->request('GET', $url);

        $this->assertResponseIsSuccessful();
        $html = (string) $client->getResponse()->getContent();
        foreach (['tel:', 'mailto:', 'atlas.microsoft.com', 'adsbygoogle'] as $needle) {
            $this->assertStringNotContainsString($needle, $html, sprintf('"%s" must not appear on %s', $needle, $url));
        }
    }

    /** Google Analytics waits for consent: gtag.js is injected by window.loadAnalytics, never by a script tag. */
    public function testAnalyticsWaitForConsent(): void
    {
        $client = static::createClient();
        $crawler = $client->request('GET', '/en');

        $this->assertCount(0, $crawler->filter('script[src*="googletagmanager"]'));
        $company = static::getContainer()->get('twig')->getGlobals()['company'];
        if (($company['analytics']['google'] ?? '') === '') { // the public edition ships without an ID
            $this->assertStringNotContainsString('gtag', (string) $client->getResponse()->getContent());
            $this->assertSelectorNotExists('[data-consent]');

            return;
        }
        $this->assertStringContainsString("analytics_storage: 'denied'", (string) $client->getResponse()->getContent());
        $this->assertSelectorExists('[data-consent][hidden] [data-consent-choice="granted"]');
    }

    public static function publicPages(): iterable
    {
        foreach (['fr', 'en', 'ar'] as $locale) {
            yield "home $locale" => ["/$locale"];
            yield "contact $locale" => ["/$locale/contact"];
            yield "about $locale" => ["/$locale/aboutus"];
            yield "terms $locale" => ["/$locale/terms"];
        }
    }

    public function testPublicFileDownloadIsGone(): void
    {
        $client = static::createClient();
        $client->request('GET', '/downloadFile/anything.pdf');

        $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
    }

    public function testAdminFileDownloadRequiresLogin(): void
    {
        $client = static::createClient();
        $client->request('GET', '/admin/settings/downloadFile/anything.pdf');

        $this->assertResponseRedirects();
        $this->assertStringContainsString('/login', (string) $client->getResponse()->headers->get('Location'));
    }

    public function testVisitorMessageIsStoredAsEscapedParagraphs(): void
    {
        static::createClient();
        $form = static::getContainer()->get('form.factory')->create(ContactType::class, null, ['csrf_protection' => false]);
        $form->submit([
            'name' => 'x', 'email' => 'x@example.com', 'subject' => 'x',
            'message' => "Hi <script>alert(1)</script>\r\nsecond line\r\n\r\n<b>Bye</b>",
        ]);

        $this->assertSame('<p>Hi &lt;script&gt;alert(1)&lt;/script&gt;<br>' . "\n" . 'second line</p><p>&lt;b&gt;Bye&lt;/b&gt;</p>', $form->getData()->getMessage());
    }

    public function testTheMessageIsAPlainTextarea(): void
    {
        $client = static::createClient();
        $client->request('GET', '/en/contact');

        $this->assertSelectorExists('textarea[name="contact[message]"]');
        $this->assertStringNotContainsString('ckeditor', (string) $client->getResponse()->getContent());
    }

    public function testEmailPreviewRouteIsGone(): void
    {
        $client = static::createClient();
        $client->request('GET', '/email/en');

        $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
    }
}
