<?php

namespace App\Tests\Application;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/** The company shown by the templates comes from config/packages/company.yaml (Twig global `company`). */
class CompanyProfileTest extends WebTestCase
{
    public function testPagesUseTheCompanyProfile(): void
    {
        $browser = static::createClient();
        /** @var array{name: string, website: string, logo: string, social: array<string, string>} $company */
        $company = static::getContainer()->getParameter('app.company');
        $crawler = $browser->request('GET', '/fr');
        $this->assertResponseIsSuccessful();

        $organization = null;
        foreach ($crawler->filter('script[type="application/ld+json"]') as $script) {
            $data = json_decode((string) $script->textContent, true, flags: JSON_THROW_ON_ERROR);
            if (($data['@type'] ?? null) === 'Organization') {
                $organization = $data;
            }
        }
        $this->assertIsArray($organization, 'valid Organization JSON-LD');
        $this->assertSame($company['name'], $organization['name']);
        $this->assertSame(array_values($company['social']), $organization['sameAs']);

        foreach ($company['social'] as $url) {
            $this->assertCount(1, $crawler->filter(sprintf('footer a[href="%s"]', $url)));
        }
        $this->assertSelectorTextContains('.footer-legal', $company['name']);
    }
}
