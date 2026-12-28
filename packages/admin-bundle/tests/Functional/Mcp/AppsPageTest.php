<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Tests\Functional\Mcp;

use AjroudSoftwares\AdminBundle\Mcp\AgentPermissions;
use AjroudSoftwares\AdminBundle\Change\Entity\HeldChange;

/** The page where a person opens records to AI apps, sees what they did and revokes them. */
final class AppsPageTest extends McpTestCase
{
    private const array ADMIN = ['PHP_AUTH_USER' => 'admin', 'PHP_AUTH_PW' => 'admin'];

    public function testAPersonOpensRecordsAndRevokesAnApp(): void
    {
        $token = $this->connect()['access_token'];
        $page = $this->browser->request('GET', '/admin/ai-apps', server: self::ADMIN);
        $this->assertResponseIsSuccessful();
        $this->assertStringContainsString(self::ENDPOINT, $page->filter('main')->text());
        $this->assertSelectorExists('nav a[href="/admin/ai-apps"]');
        $this->assertSelectorExists('input[name="access[article]"][value="none"][checked]');
        $form = $page->filter('form[action$="/permissions"] button')->form(['access[article]' => 'draft']);
        $this->browser->submit($form, serverParameters: self::ADMIN);
        $this->assertResponseRedirects('/admin/ai-apps');
        $this->assertContains('article_update', $this->toolNames($token));

        $id = (string) $this->article('Article 05')->getId();
        $this->tool($token, 'article_update', ['id' => $id, 'values' => ['title' => ['en' => 'Proposed']]]);
        $page = $this->browser->request('GET', '/admin/ai-apps', server: self::ADMIN);
        $this->assertStringContainsString('article #' . $id, $page->filter('#changes')->text());
        $this->assertAnySelectorTextContains('td code', 'article_update');
        $this->assertStringNotContainsString('Proposed', $page->filter('main')->text());
        $this->browser->submit($page->filter('form[action$="/discard"] button')->form(), serverParameters: self::ADMIN);
        $this->assertSame(0, $this->em()->getRepository(HeldChange::class)->count());

        $page = $this->browser->request('GET', '/admin/ai-apps', server: self::ADMIN);
        $this->browser->submit($page->filter('form[action$="/revoke"] button')->form(), serverParameters: self::ADMIN);
        $this->rpc($token, 'ping');
        $this->assertResponseStatusCodeSame(401);
    }

    public function testOnlyTheAdminRoleAndOnlyFromThePage(): void
    {
        $this->browser->request('GET', '/admin/ai-apps', server: ['PHP_AUTH_USER' => 'writer', 'PHP_AUTH_PW' => 'writer']);
        $this->assertResponseStatusCodeSame(403);
        $this->browser->request('POST', '/admin/ai-apps/permissions', ['access' => ['article' => 'write']], server: self::ADMIN);
        $this->assertResponseStatusCodeSame(403);
        $permissions = static::getContainer()->get(AgentPermissions::class);
        $this->assertInstanceOf(AgentPermissions::class, $permissions);
        $this->assertSame('none', $permissions->level('article')->value);
    }

    public function testWithoutItsTablesThePageSaysWhatToDo(): void
    {
        $token = $this->connect()['access_token'];
        foreach (['mcp_grant', 'mcp_client', 'mcp_permission', 'admin_change', 'mcp_call'] as $table) {
            $this->em()->getConnection()->executeStatement('DROP TABLE ' . $table);
        }
        $this->browser->request('GET', '/admin/ai-apps', server: self::ADMIN);
        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('.alert-warning', 'run the database migrations');
        $this->rpc($token, 'ping');
        $this->assertResponseStatusCodeSame(503, 'not a 401: apps would throw their tokens away');
        $this->json('/oauth/register', ['redirect_uris' => [self::REDIRECT]]);
        $this->assertResponseStatusCodeSame(503);
    }
}
