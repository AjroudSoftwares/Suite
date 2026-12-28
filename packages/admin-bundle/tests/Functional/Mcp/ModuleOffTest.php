<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Tests\Functional\Mcp;

use AjroudSoftwares\AdminBundle\Mcp\AgentTokens;
use AjroudSoftwares\AdminBundle\Tests\App\DemoData;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/** The modules are off by default: no routes, no tables, no menu entry. The other tests of the bundle run this way. */
final class ModuleOffTest extends WebTestCase
{
    public function testNothingOfTheModuleExists(): void
    {
        $browser = static::createClient([], ['PHP_AUTH_USER' => 'admin', 'PHP_AUTH_PW' => 'admin']);
        $manager = static::getContainer()->get(EntityManagerInterface::class);
        $this->assertInstanceOf(EntityManagerInterface::class, $manager);
        DemoData::load($manager);
        $this->assertSame([], array_values(array_filter($manager->getConnection()->createSchemaManager()->introspectTableNames(), static fn (object $name): bool => preg_match('/\b(mcp|admin)_/', (string) $name->toString()) === 1)));
        $this->assertFalse(static::getContainer()->has(AgentTokens::class));
        $routes = static::getContainer()->get('router')->getRouteCollection();
        $this->assertSame([], array_values(array_filter(array_keys($routes->all()), static fn (string $name): bool => str_contains($name, 'mcp'))));
        foreach (['/mcp', '/oauth/authorize', '/oauth/register', '/.well-known/oauth-authorization-server', '/admin/ai-apps'] as $path) {
            $browser->request($path === '/oauth/register' ? 'POST' : 'GET', $path);
            $this->assertResponseStatusCodeSame(404, $path);
        }
        $browser->request('GET', '/admin/');
        $this->assertSelectorNotExists('a[href*="ai-apps"]');
    }
}
