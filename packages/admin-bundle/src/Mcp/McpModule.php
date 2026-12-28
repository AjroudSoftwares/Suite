<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Mcp;

use AjroudSoftwares\AdminBundle\Change\ChangeModule;
use Doctrine\Bundle\DoctrineBundle\DependencyInjection\Compiler\DoctrineOrmMappingsPass;
use Symfony\Component\Config\Definition\Builder\ArrayNodeDefinition;
use Symfony\Component\Config\Definition\Builder\TreeBuilder;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpClient\HttpClient;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\RateLimiter\Storage\CacheStorage;

use function Symfony\Component\DependencyInjection\Loader\Configurator\inline_service;
use function Symfony\Component\DependencyInjection\Loader\Configurator\service;

/**
 * Turns the module on: its configuration, its services (config/mcp.php) and its tables. Off, none of them exist.
 *
 * @phpstan-type McpConfig array{enabled: bool, path: string, page: string, name: ?string, instructions: string, admin_tools: bool, oauth_only: bool, rate_limit: int, max_body: int, allowed_origins: list<string>, redirect_schemes: list<string>}
 *
 * @internal
 */
final class McpModule
{
    /** Container parameter that exists only when the module is enabled. */
    private const string ENABLED = 'ajroud_admin.mcp.enabled';

    /** @return ArrayNodeDefinition<TreeBuilder<'array'>> */
    public static function configuration(): ArrayNodeDefinition
    {
        $path = static fn (mixed $v): bool => !\is_string($v) || preg_match('#^/[A-Za-z0-9/_.-]*[A-Za-z0-9]$#D', $v) !== 1;
        $node = (new TreeBuilder('mcp'))->getRootNode();
        $node
            ->info('MCP server: AI apps connect with a login and work on the records opened to them (docs/how-to/connect-ai-apps.md). Off: no routes, no tables, no menu entry.')
            ->canBeEnabled()
            ->children()
                ->scalarNode('path')
                    ->info('Address of the MCP server on the site. Its firewall must cover the same path.')
                    ->defaultValue('/mcp')
                    ->validate()->ifTrue($path)->thenInvalid('mcp.path must be a path such as /mcp, got %s.')->end()
                ->end()
                ->scalarNode('page')
                    ->info('Path of the "AI apps" page, below the admin\'s prefix.')
                    ->defaultValue('/ai-apps')
                    ->validate()->ifTrue($path)->thenInvalid('mcp.page must be a path such as /ai-apps, got %s.')->end()
                ->end()
                ->scalarNode('name')->info('Name AI apps show for this server. Default: the title.')->defaultNull()->end()
                ->scalarNode('instructions')->info('What AI apps are told about your site when they connect.')->defaultValue('')->end()
                ->booleanNode('admin_tools')->info('Offers list, get, create and update tools for each admin opened on the "AI apps" page. false: only your own ToolProvider services.')->defaultTrue()->end()
                ->booleanNode('oauth_only')->info('Refuses requests that do not come from a connected app. false: your firewall may accept other tokens; they are limited by their user\'s rights only.')->defaultTrue()->end()
                ->integerNode('rate_limit')->info('Requests per minute for each connected app, and for each IP address that is logging in. 0: no limit (use it if your site has its own).')->defaultValue(120)->min(0)->end()
                ->integerNode('max_body')->info('Largest request, in bytes.')->defaultValue(1048576)->min(1024)->end()
                ->arrayNode('allowed_origins')->info('Other sites whose pages may call the server from a browser, such as https://example.com. AI apps do not need it.')->scalarPrototype()->end()->end()
                ->arrayNode('redirect_schemes')
                    ->info('Schemes of the desktop apps that may come back through their own address (cursor://…) after the login.')
                    ->scalarPrototype()->end()
                    ->defaultValue(['cursor', 'vscode', 'vscode-insiders'])
                ->end()
            ->end();

        return $node;
    }

    /** @param McpConfig $config */
    public static function load(array $config, string $title, ContainerConfigurator $container): void
    {
        $container->import('../config/changes.php');
        $container->import('../config/mcp.php');
        $container->parameters()->set(self::ENABLED, true)->set(ChangeModule::ENABLED, true);
        $services = $container->services();
        $services->get(McpSettings::class)->args([
            $config['path'],
            $config['page'],
            $config['name'] ?? $title,
            $config['instructions'],
            $config['oauth_only'],
            $config['rate_limit'],
            $config['max_body'],
            $config['allowed_origins'],
            $config['redirect_schemes'],
        ]);
        if ($config['rate_limit'] > 0) {
            if (!class_exists(RateLimiterFactory::class)) {
                throw new \LogicException('ajroud_admin.mcp.rate_limit needs a package: run "composer require symfony/rate-limiter", or set it to 0.');
            }
            $limit = ['id' => 'ajroud_admin_mcp', 'policy' => 'sliding_window', 'limit' => $config['rate_limit'], 'interval' => '1 minute'];
            $services->get(RequestLimiter::class)->args([inline_service(RateLimiterFactory::class)->args([$limit, inline_service(CacheStorage::class)->args([service('cache.app')])])]);
        }
        if (!$config['admin_tools']) {
            $services->remove(Record\AdminTools::class);
        }
    }

    /** Maps the module's tables, only when it is enabled: decided late, so that any bundle can turn it on. */
    public static function mapping(): CompilerPassInterface
    {
        return DoctrineOrmMappingsPass::createAttributeMappingDriver([__NAMESPACE__ . '\Entity'], [__DIR__ . '/Entity'], enabledParameter: self::ENABLED);
    }

    public static function readsClientDocuments(): bool
    {
        return class_exists(HttpClient::class);
    }
}
