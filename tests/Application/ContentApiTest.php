<?php

namespace App\Tests\Application;

use App\Entity\Admin;
use App\Entity\Service;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

class ContentApiTest extends WebTestCase
{
    private const TOKEN = 'test-token-0123456789abcdef0123456789abcdef';

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
    }

    public function testTokenIsRequired(): void
    {
        $this->client->request('GET', '/api/content');
        $this->assertResponseStatusCodeSame(401);
        $this->client->request('GET', '/api/content', server: ['HTTP_AUTHORIZATION' => 'Bearer wrong']);
        $this->assertResponseStatusCodeSame(401);
        $this->assertEmpty($this->client->getResponse()->headers->getCookies(), 'no session');
    }

    public function testSchema(): void
    {
        $data = $this->call('GET', '/api/content');
        $this->assertResponseIsSuccessful();
        $this->assertSame(['service', 'article', 'project', 'sticky_flash', 'button'], array_slice(array_keys($data['resources']), 0, 5));
        $this->assertTrue($data['resources']['service']['fields']['title']['translatable']);
        $this->assertSame('ref', $data['resources']['quote']['fields']['prospect']['type']);
        $this->assertSame('prospect|client', $data['resources']['quote']['fields']['prospect']['resource']);
        $this->assertArrayNotHasKey('password', $data['resources']['user']['fields']);
        $this->assertArrayNotHasKey('roles', $data['resources']['user']['fields']);
    }

    /** Writes are Enterprise (ContentApiWrites, from a module); `composer check` also runs this file without modules. */
    public function testCommunityEditionIsReadOnly(): void
    {
        if ($this->call('GET', '/api/content')['writable']) {
            $this->markTestSkipped('Enterprise modules installed: writes are tested below.');
        }
        $data = $this->call('POST', '/api/content/service', ['title' => ['fr' => 'Audit']]);
        $this->assertResponseStatusCodeSame(403);
        $this->assertStringContainsString('read-only in the Community edition', $data['error']);
        $this->call('GET', '/api/content/service');
        $this->assertResponseIsSuccessful();
    }

    public function testCreateAndUpdateWithTranslations(): void
    {
        $this->requireWrites();
        $created = $this->call('POST', '/api/content/service', [
            'title' => ['fr' => 'Audit de code', 'en' => 'Code audit'],
            'description' => ['fr' => '<p>Texte</p>'],
        ]);
        $this->assertResponseStatusCodeSame(201);
        $this->assertSame(['fr' => 'Audit de code', 'en' => 'Code audit', 'ar' => null], $created['title']);
        $this->assertStringEndsWith('/fr/services/' . $created['id'] . '-audit-de-code', $created['url']);

        $updated = $this->call('PATCH', '/api/content/service/' . $created['id'], ['title' => ['ar' => 'تدقيق الشيفرة'], 'disabled' => true]);
        $this->assertResponseIsSuccessful();
        $this->assertSame(['fr' => 'Audit de code', 'en' => 'Code audit', 'ar' => 'تدقيق الشيفرة'], $updated['title']);
        $this->assertTrue($updated['disabled']);

        $em = static::getContainer()->get(EntityManagerInterface::class);
        $service = $em->find(Service::class, $created['id']);
        $this->assertSame('admin', $service->getModifiedBy()?->getUserIdentifier(), 'author recorded');

        // The public page shows the new language at once.
        $this->call('PATCH', '/api/content/service/' . $created['id'], ['disabled' => false]);
        $this->client->request('GET', '/en/services/' . $created['id'] . '-code-audit');
        $this->assertSelectorTextContains('h1', 'Code audit');
    }

    public function testRejectsBadInput(): void
    {
        $this->requireWrites();
        $this->call('POST', '/api/content/service', ['description' => ['fr' => 'x']]);
        $this->assertResponseStatusCodeSame(400, 'title required');
        $this->call('POST', '/api/content/service', ['title' => 'Pas un objet']);
        $this->assertResponseStatusCodeSame(400, 'translated field needs an object');
        $this->call('POST', '/api/content/service', ['title' => ['fr' => 'x'], 'prospects' => []]);
        $this->assertResponseStatusCodeSame(400, 'unknown field');
        $this->call('POST', '/api/content/service', ['title' => ['fr' => 'x'], 'images' => 'a.png']);
        $this->assertResponseStatusCodeSame(400, 'read-only field');
        $this->call('POST', '/api/content/button', ['stickyFlash' => 999, 'url' => '/fr', 'label' => ['fr' => 'Go']]);
        $this->assertResponseStatusCodeSame(400, 'unknown parent');
        $this->call('POST', '/api/content/project', ['title' => ['fr' => 'x'], 'link' => 'javascript:alert(1)']);
        $this->assertResponseStatusCodeSame(400, 'unsafe link');
        $this->call('DELETE', '/api/content/service/1');
        $this->assertResponseStatusCodeSame(405, 'no delete');
        $this->call('GET', '/api/content/admin');
        $this->assertResponseStatusCodeSame(404, 'unknown resource');
    }

    public function testArticleDraftThenPublished(): void
    {
        $this->requireWrites();
        $article = $this->call('POST', '/api/content/article', ['title' => ['fr' => 'Premier article'], 'content' => ['fr' => '<p>Bonjour</p>']]);
        $this->assertResponseStatusCodeSame(201);
        $this->assertNull($article['publishedAt']);

        $article = $this->call('PATCH', '/api/content/article/' . $article['id'], ['publishedAt' => '2026-01-15']);
        $this->assertStringStartsWith('2026-01-15', $article['publishedAt']);
        $this->client->request('GET', '/fr/insights');
        $this->assertSelectorTextContains('.article-card', 'Premier article');
    }

    public function testBusinessData(): void
    {
        $this->requireWrites();
        $service = $this->call('POST', '/api/content/service', ['title' => ['fr' => 'Audit']]);
        $prospect = $this->call('POST', '/api/content/prospect', ['username' => 'ACME', 'email' => 'acme@example.com', 'services' => [$service['id']]]);
        $this->assertResponseStatusCodeSame(201);
        $this->assertSame([$service['id']], $prospect['services']);

        $quote = $this->call('POST', '/api/content/quote', ['prospect' => $prospect['id'], 'amount' => 1200.5, 'tva' => 19, 'services' => [$service['id']]]);
        $this->assertResponseStatusCodeSame(201);
        $this->assertSame(26, strlen($quote['id']), 'ULID id');
        $this->assertSame($prospect['id'], $quote['prospect']);

        $quote = $this->call('PATCH', '/api/content/quote/' . $quote['id'], ['devise' => 'TND']);
        $this->assertResponseIsSuccessful();
        $this->assertSame('TND', $quote['devise']);
        $this->assertSame([$quote['id']], $this->call('GET', '/api/content/prospect/' . $prospect['id'])['quotes']);

        // Line items: the quote's amount becomes their sum.
        $line = $this->call('POST', '/api/content/document_line', ['document' => $quote['id'], 'description' => 'Audit, 3 days', 'quantity' => 3, 'unit' => 'jour', 'unitPrice' => 450]);
        $this->assertResponseStatusCodeSame(201);
        $quote = $this->call('GET', '/api/content/quote/' . $quote['id']);
        $this->assertSame([$line['id']], $quote['lines']);
        $this->assertEquals(1350, $quote['amount']);
        $this->call('POST', '/api/content/document_line', ['document' => $quote['id']]);
        $this->assertResponseStatusCodeSame(400, 'a line needs a description');

        $this->call('POST', '/api/content/quote', ['prospect' => 99999]);
        $this->assertResponseStatusCodeSame(400, 'unknown prospect');
        $this->call('PATCH', '/api/content/prospect/' . $prospect['id'], ['quotes' => []]);
        $this->assertResponseStatusCodeSame(400, 'inverse side is read-only');

        $list = $this->call('GET', '/api/content/prospect?limit=1');
        $this->assertCount(1, $list['items']);
        $this->assertGreaterThanOrEqual(1, $list['total']);
    }

    public function testUsersAreReadOnlyWithoutSecrets(): void
    {
        $users = $this->call('GET', '/api/content/user');
        $this->assertResponseIsSuccessful();
        $this->assertSame('admin', $users['items'][0]['username']);
        $this->assertArrayNotHasKey('password', $users['items'][0]);
        $this->assertArrayNotHasKey('roles', $users['items'][0]);

        $this->call('POST', '/api/content/user', ['username' => 'intruder']);
        $this->assertResponseStatusCodeSame(405);
        $this->call('PATCH', '/api/content/user/' . $users['items'][0]['id'], ['email' => 'x@example.com']);
        $this->assertResponseStatusCodeSame(405);
    }

    public function testMissingTableBeforeItsMigration(): void
    {
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->getConnection()->executeStatement('ALTER TABLE article RENAME TO article_hidden');
        try {
            $data = $this->call('GET', '/api/content/article');
            $this->assertResponseStatusCodeSame(503);
            $this->assertStringContainsString('"article"', $data['error']);
        } finally {
            $em->getConnection()->executeStatement('ALTER TABLE article_hidden RENAME TO article');
        }
    }

    public function testErrorsAreJson(): void
    {
        $data = $this->call('GET', '/api/content/service/999999');
        $this->assertResponseStatusCodeSame(404);
        $this->assertSame('Not found.', $data['error']);
    }

    public function testAdminUserWithoutAdminRoleIsRefused(): void
    {
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $admin = $em->getRepository(Admin::class)->findOneBy(['username' => 'admin']);
        $roles = $admin->getRoles();
        $admin->setRoles(['ROLE_MARKETING']);
        $em->flush();
        try {
            $this->call('GET', '/api/content');
            $this->assertResponseStatusCodeSame(403);
        } finally {
            $admin->setRoles($roles);
            $em->flush();
        }
    }

    private function requireWrites(): void
    {
        if (!$this->call('GET', '/api/content')['writable']) {
            $this->markTestSkipped('Community edition: the data API is read-only (testCommunityEditionIsReadOnly).');
        }
    }

    /** @param array<string, mixed>|null $body */
    private function call(string $method, string $uri, ?array $body = null): ?array
    {
        $this->client->request($method, $uri, server: [
            'HTTP_AUTHORIZATION' => 'Bearer ' . self::TOKEN,
            'CONTENT_TYPE' => 'application/json',
        ], content: $body === null ? null : json_encode($body));

        return json_decode((string) $this->client->getResponse()->getContent(), true);
    }
}
