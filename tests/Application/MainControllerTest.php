<?php

namespace App\Tests\Application;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;

/** The public site's core pages: home, contact, about, terms (docs/14). A module may replace their templates. */
class MainControllerTest extends WebTestCase
{
    public function testIndex(): void
    {
        $client = static::createClient();
        $client->request('GET', '/en');

        $this->assertResponseStatusCodeSame(Response::HTTP_OK);
        $title = $client->getCrawler()->filter('title')->text();
        $this->assertNotSame('', trim($title));
        $this->assertStringNotContainsString('%company%', $title);
    }

    public function testContactCloudflareFail(): void
    {
        $client = static::createClient();
        $crawler = $client->request('GET', '/en/contact');

        $form = $crawler->selectButton('Send')->form([
            'contact[name]' => 'John Doe',
            'contact[email]' => 'john@example.com',
            'contact[subject]' => 'Test Subject',
            'contact[message]' => 'Test Message',
        ]);
        $client->submit($form);

        $this->assertResponseStatusCodeSame(Response::HTTP_OK);
        $this->assertSelectorTextContains('.alert-danger', 'Please verify that you are not a robot');
    }

    public function testAboutUs(): void
    {
        $client = static::createClient();
        $client->request('GET', '/en/aboutus');

        $this->assertResponseStatusCodeSame(Response::HTTP_OK);
        $this->assertAnySelectorTextContains('h1', 'Who Are We?');
    }

    public function testTerms(): void
    {
        $client = static::createClient();
        $client->request('GET', '/en/terms');
        $this->assertResponseStatusCodeSame(Response::HTTP_OK);
        // The first heading of this install's terms text (product or company overlay).
        preg_match('#<h[1-3][^>]*>(.*?)</h[1-3]>#s', static::getContainer()->get('translator')->trans('aboutus.terms', [], 'messages', 'en'), $heading);
        $this->assertAnySelectorTextContains('h1, h2, h3', html_entity_decode(strip_tags($heading[1])));
    }

    public function testTheSimpleSiteLinksToLoginAndDocumentation(): void
    {
        $client = static::createClient();
        if (isset(static::getContainer()->getParameter('kernel.bundles')['WebsiteBundle'])) {
            $this->markTestSkipped('A module replaces the simple site.');
        }
        $client->request('GET', '/fr');

        $this->assertResponseIsSuccessful();
        $this->assertSelectorExists('header a[href="/fr/login"]');
        $documentation = static::getContainer()->getParameter('app.company')['documentation'] ?? '';
        if ($documentation !== '') {
            $this->assertSelectorExists(sprintf('header a[href="%s"]', $documentation));
        }
        foreach (['/fr/aboutus', '/fr/contact'] as $link) {
            $this->assertSelectorExists(sprintf('header a[href="%s"]', $link));
        }
    }
}
