<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Tests\Unit;

use AjroudSoftwares\AdminBundle\AjroudAdminBundle;
use AjroudSoftwares\AdminBundle\Config\AdminConfig;
use AjroudSoftwares\AdminBundle\Config\Action;
use AjroudSoftwares\AdminBundle\Mcp\AccessLevel;
use AjroudSoftwares\AdminBundle\Mcp\McpSettings;
use AjroudSoftwares\AdminBundle\Mcp\McpUrls;
use AjroudSoftwares\AdminBundle\Mcp\McpRouteLoader;
use AjroudSoftwares\AdminBundle\Mcp\OAuth\ClientDocument;
use AjroudSoftwares\AdminBundle\Mcp\OAuth\InvalidClient;
use AjroudSoftwares\AdminBundle\Mcp\RequestLimiter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\NoPrivateNetworkHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\RateLimiter\Storage\InMemoryStorage;
use Symfony\Component\Routing\Generator\UrlGenerator;
use Symfony\Component\Routing\RequestContext;

/** Protections of the MCP module that the functional tests replace or do not reach. */
final class McpSafetyTest extends TestCase
{
    /** @return iterable<string, array{string}> */
    public static function privateAddresses(): iterable
    {
        foreach (['127.0.0.1', '10.0.0.5', '192.168.1.1', '172.16.0.1', '169.254.169.254', '[::1]', '[fd00::1]', '[::ffff:127.0.0.1]', '0.0.0.0', 'localhost'] as $host) {
            yield $host => [$host];
        }
    }

    #[DataProvider('privateAddresses')]
    public function testTheServerIsNeverMadeToCallItsOwnNetwork(string $host): void
    {
        $asked = 0;
        $inner = new MockHttpClient(static function () use (&$asked): MockResponse {
            ++$asked;

            return new MockResponse('{}');
        });
        $settings = new McpSettings('/mcp', '/ai-apps', 'x', '', true, 0, 1000, [], []);
        $urls = new McpUrls(new UrlGenerator(McpRouteLoader::serverRoutes('/mcp'), new RequestContext(host: 'admin.example')), $settings);
        try {
            (new ClientDocument($settings, $urls, new NoPrivateNetworkHttpClient($inner)))->read("https://$host/client.json");
            $this->fail('Accepted.');
        } catch (InvalidClient $e) {
            $this->assertSame('The app\'s metadata document could not be read.', $e->getMessage());
        }
        $this->assertSame(0, $asked);
    }

    public function testTheContainerUsesTheClientThatRefusesPrivateNetworks(): void
    {
        $container = $this->container(['mcp' => ['enabled' => true]]);
        $this->assertSame(NoPrivateNetworkHttpClient::class, $container->getDefinition('ajroud_admin.mcp.http_client')->getClass());
        $argument = $container->getDefinition(ClientDocument::class)->getArgument('$http');
        $this->assertInstanceOf(Reference::class, $argument);
        $this->assertSame('ajroud_admin.mcp.http_client', (string) $argument);
        $this->assertNotNull($container->getDefinition(RequestLimiter::class)->getArgument(0), 'requests are limited by default');
    }

    public function testTheModuleIsOffByDefault(): void
    {
        $this->assertFalse($this->container([])->hasDefinition(McpSettings::class));
        $this->assertFalse($this->container(['mcp' => ['enabled' => false]])->hasDefinition(McpSettings::class));
    }

    public function testRequestsAreLimited(): void
    {
        $limiter = new RequestLimiter(new RateLimiterFactory(['id' => 'x', 'policy' => 'fixed_window', 'limit' => 2, 'interval' => '1 minute'], new InMemoryStorage()));
        $limiter->check(new Request(), key: 'grant-1');
        $limiter->check(new Request(), key: 'grant-1');
        $limiter->check(new Request(), key: 'grant-2');
        try {
            $limiter->check(new Request(), key: 'grant-1');
            $this->fail('Accepted.');
        } catch (TooManyRequestsHttpException $e) {
            $this->assertArrayHasKey('Retry-After', $e->getHeaders());
        }
        $this->expectException(HttpException::class);
        (new RequestLimiter())->check(new Request(content: str_repeat('x', 11)), 10);
    }

    public function testLevelsAndRules(): void
    {
        $this->assertTrue(AccessLevel::Write->includes(AccessLevel::Draft));
        $this->assertFalse(AccessLevel::Read->includes(AccessLevel::Draft));
        $config = (new AdminConfig())->disable(Action::Delete);
        $this->assertTrue($config->agents()->isPublic(new \stdClass()), 'public until the admin says otherwise');
        $rules = $config->agents()->protect('status')->hide('notes')->publicWhen(static fn (\stdClass $o): bool => isset($o->online));
        $this->assertFalse($rules->isPublic(new \stdClass()));
        $this->assertTrue($rules->isPublic((object) ['online' => 1]));
        $config->lock();
        $this->expectException(\LogicException::class);
        $config->agents()->protect('title');
    }

    /** @param array<string, mixed> $config */
    private function container(array $config): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $container->setParameter('kernel.project_dir', __DIR__);
        $container->setParameter('kernel.environment', 'prod');
        $container->setParameter('kernel.build_dir', sys_get_temp_dir());
        $extension = (new AjroudAdminBundle())->getContainerExtension();
        \assert($extension !== null);
        $extension->load([$config], $container);

        return $container;
    }
}
