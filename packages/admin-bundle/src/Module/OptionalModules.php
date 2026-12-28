<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Module;

use AjroudSoftwares\AdminBundle\Change\ChangeModule;
use AjroudSoftwares\AdminBundle\Record\DeletedRecordListener;
use AjroudSoftwares\AdminBundle\Resource\ResourceRegistry;
use AjroudSoftwares\AdminBundle\Routing\AdminRouteLoader;
use Doctrine\Bundle\DoctrineBundle\DependencyInjection\Compiler\DoctrineOrmMappingsPass;
use Symfony\Component\Config\Definition\Builder\ArrayNodeDefinition;
use Symfony\Component\Config\Definition\Builder\TreeBuilder;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

/**
 * The optional features with a switch under ajroud_admin: each has its services (config/<name>.php), its entities and
 * its routes (ModuleRoutes). Off, the default, none of them exist. An admin then asks for the feature in configure().
 * See docs/decisions/0012-optional-features.md.
 *
 * @internal
 */
final class OptionalModules
{
    /** Name => folder of its Entity/ under src/, and its tables with a row for a record, emptied when it is deleted. */
    private const array MODULES = [
        'publishing' => ['Publishing', ['admin_revision', 'admin_change', 'admin_schedule'], 'Publishing features for the admins that ask for them: workflow, right to publish, status by language (docs/how-to/publish-content.md). false: no tables, no routes.'],
        'editing' => ['Editing', ['admin_open_form'], 'Safer editing for the admins that ask for it: unsaved text is kept, two people do not overwrite each other (docs/how-to/edit-together.md). false: no tables, no routes.'],
        'media' => ['Media', [], 'Media library: every uploaded image, to use again, with alternative text, credit and licence (docs/how-to/media-library.md). false: no tables, no routes.'],
        'sources' => ['Source', ['admin_source'], 'Sources and citations for the records of the admins that ask for it (docs/how-to/cite-sources.md). false: no tables, no routes.'],
        'comments' => ['Comment', ['admin_comment'], 'Editorial comments on the records of the admins that ask for it, on a field or a passage (docs/how-to/comment-on-content.md). false: no tables, no routes.'],
        'two_factor' => ['TwoFactor', [], 'Two-factor login with an authenticator app (docs/how-to/two-factor-login.md). true: each user may turn it on. required: everyone who opens the admin must. false: no tables, no routes.'],
        'search' => ['Search', [], 'Search engine for your site, kept up to date with the public texts of the admins that ask for it (docs/how-to/search-your-site.md). Off: no tables, no routes.'],
    ];

    /** The "features" switches, added under ajroud_admin. */
    public static function configuration(ArrayNodeDefinition $root): void
    {
        foreach (self::MODULES as $name => [, , $info]) {
            if ($name === 'search') {
                $root->append(self::search($info));

                continue;
            }
            $node = $name === 'two_factor'
                ? new TreeBuilder($name, 'enum')->getRootNode()->values([false, true, 'required'])
                : new TreeBuilder($name, 'boolean')->getRootNode();
            $root->append($node->info($info)->defaultFalse());
        }
    }

    private static function search(string $info): ArrayNodeDefinition
    {
        $node = new TreeBuilder('search')->getRootNode();
        $node->info($info)->canBeEnabled()->children()
            ->scalarNode('url')->info('Address of Meilisearch.')->defaultValue('http://localhost:7700')->cannotBeEmpty()->end()
            ->scalarNode('key')->info('Its API key, with the right to search, to write documents and settings. Keep it in an environment variable.')->defaultValue('')->end()
            ->scalarNode('prefix')->info('Start of the names of the indexes, when several apps share one Meilisearch (letters, digits, - and _).')->defaultValue('')->end();

        return $node;
    }

    /** Their entities are mapped only when they are on: decided late, so that any bundle can turn one on. */
    public static function mappings(ContainerBuilder $container): void
    {
        foreach (self::MODULES as $name => [$folder]) {
            $container->addCompilerPass(DoctrineOrmMappingsPass::createAttributeMappingDriver(
                ['AjroudSoftwares\AdminBundle\\' . $folder . '\Entity'],
                [\dirname(__DIR__) . '/' . $folder . '/Entity'],
                enabledParameter: self::parameter($name),
            ));
        }
    }

    /**
     * @param array<string, mixed> $config
     */
    public static function load(array $config, bool $mcp, ContainerConfigurator $container): void
    {
        $modules = array_keys(array_filter(self::MODULES, static fn (string $name): bool => self::isOn($config[$name] ?? false), \ARRAY_FILTER_USE_KEY));
        $tables = [];
        foreach ($modules as $name) {
            $container->import(\sprintf('../config/%s.php', $name));
            $tools = \sprintf('/config/%s_mcp.php', $name);
            if ($mcp && is_file(\dirname(__DIR__, 2) . $tools)) {
                $container->import('..' . $tools);
            }
            $container->parameters()->set(self::parameter($name), true);
            $tables = [...$tables, ...self::MODULES[$name][1]];
        }
        if (\in_array('publishing', $modules, true)) {
            $container->import('../config/changes.php');
            $container->parameters()->set(ChangeModule::ENABLED, true);
        }
        $container->parameters()->set('ajroud_admin.two_factor.required', ($config['two_factor'] ?? false) === 'required');
        // Without "enabled": that parameter, even false, would map the entity (see mappings()).
        foreach (\is_array($config['search'] ?? null) ? array_diff_key($config['search'], ['enabled' => true]) : [] as $name => $value) {
            $container->parameters()->set('ajroud_admin.search.' . $name, $value);
        }
        $container->services()->get(ResourceRegistry::class)->arg('$modules', $modules);
        $container->services()->get(AdminRouteLoader::class)->arg('$modules', $modules);
        if ($tables !== []) {
            $container->services()->set(DeletedRecordListener::class)->autowire()->autoconfigure()
                ->arg('$tables', $tables)->arg('$states', \in_array('publishing', $modules, true));
        }
    }

    private static function isOn(mixed $setting): bool
    {
        return \is_array($setting) ? ($setting['enabled'] ?? false) === true : $setting !== false;
    }

    /** A container parameter that exists only when the module is on. */
    private static function parameter(string $name): string
    {
        return \sprintf('ajroud_admin.%s.enabled', $name);
    }
}
