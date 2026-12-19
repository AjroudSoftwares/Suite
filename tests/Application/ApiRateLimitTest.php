<?php

declare(strict_types=1);

namespace App\Tests\Application;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/** Rate limits on /api and /oauth: per IP without a token, per token with one; 429 with Retry-After past the limit. */
class ApiRateLimitTest extends WebTestCase
{
    public function testAnonymousThenToken(): void
    {
        $client = static::createClient();
        $client->disableReboot();
        $limit = (int) $_SERVER['API_RATE_LIMIT_ANONYMOUS'];
        for ($i = 0; $i < $limit; ++$i) {
            $client->request('GET', '/api/content');
            $this->assertNotSame(429, $client->getResponse()->getStatusCode());
        }
        $this->assertSame('0', $client->getResponse()->headers->get('X-RateLimit-Remaining'), 'headers on every answer');
        $client->request('GET', '/api/content');
        $this->assertResponseStatusCodeSame(429);
        $this->assertGreaterThan(0, (int) $client->getResponse()->headers->get('Retry-After'));

        $client->request('GET', '/api/content', server: ['HTTP_AUTHORIZATION' => 'Bearer some-token']);
        $this->assertNotSame(429, $client->getResponse()->getStatusCode(), 'a token has its own budget');
        $this->assertSame((string) ((int) $_SERVER['API_RATE_LIMIT'] - 1), $client->getResponse()->headers->get('X-RateLimit-Remaining'));

        $client->request('GET', '/fr');
        $this->assertNull($client->getResponse()->headers->get('X-RateLimit-Limit'), 'only the API');
    }
}
