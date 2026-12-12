<?php

declare(strict_types=1);

namespace App\Tests\Application;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/** /health: for uptime monitors. Public, so it says which check fails, never why; no session, never cached. */
final class HealthTest extends WebTestCase
{
    public function testReportsOkWithoutSessionOrCache(): void
    {
        $client = static::createClient();
        $client->request('GET', '/health');

        $this->assertResponseIsSuccessful();
        $data = json_decode((string) $client->getResponse()->getContent(), true);
        $this->assertSame('ok', $data['status']);
        $this->assertSame('ok', $data['checks']['database']);
        $this->assertStringContainsString('no-store', (string) $client->getResponse()->headers->get('Cache-Control'));
        $this->assertSame([], $client->getResponse()->headers->getCookies(), 'no session cookie');
    }
}
