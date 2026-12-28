<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle;

use AjroudSoftwares\AdminBundle\Attribute\AsAdmin;
use AjroudSoftwares\AdminBundle\Attribute\AsAdminExtension;
use AjroudSoftwares\AdminBundle\Change\ChangeModule;
use AjroudSoftwares\AdminBundle\Config\AdminSettings;
use AjroudSoftwares\AdminBundle\Dashboard\DashboardInterface;
use AjroudSoftwares\AdminBundle\Import\ProfilePresetProvider;
use AjroudSoftwares\AdminBundle\DependencyInjection\AdminPass;
use AjroudSoftwares\AdminBundle\Mcp\AppsSection;
use AjroudSoftwares\AdminBundle\Mcp\McpModule;
use AjroudSoftwares\AdminBundle\Mcp\PromptProvider;
use AjroudSoftwares\AdminBundle\Mcp\ResourceProvider;
use AjroudSoftwares\AdminBundle\Mcp\ToolProvider;
use AjroudSoftwares\AdminBundle\Module\OptionalModules;
use AjroudSoftwares\AdminBundle\Upload\PublicDirectoryStorage;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ChildDefinition;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;

/**
 * Entry point of the bundle. Configuration keys are documented in docs/reference/configuration.md
 * (generated from configure() below by bin/docs-generate).
 *
 * @phpstan-import-type McpConfig from McpModule
 */
final class AjroudAdminBundle extends AbstractBundle
{
    protected string $extensionAlias = 'ajroud_admin';

    public function getPath(): string
    {
        return \dirname(__DIR__);
    }

    public function build(ContainerBuilder $container): void
    {
        // Any service whose class has #[AsAdmin] becomes an admin (with autoconfiguration, i.e. by default).
        $container->registerAttributeForAutoconfiguration(AsAdmin::class, static function (ChildDefinition $definition): void {
            $definition->addTag(AdminPass::TAG);
        });
        $container->registerAttributeForAutoconfiguration(AsAdminExtension::class, static function (ChildDefinition $definition): void {
            $definition->addTag(AdminPass::EXTENSION_TAG);
        });
        $container->registerForAutoconfiguration(DashboardInterface::class)->addTag('ajroud_admin.dashboard');
        $container->registerForAutoconfiguration(ProfilePresetProvider::class)->addTag('ajroud_admin.profile_preset');
        $container->registerForAutoconfiguration(ToolProvider::class)->addTag('ajroud_admin.mcp_tools');
        $container->registerForAutoconfiguration(PromptProvider::class)->addTag('ajroud_admin.mcp_prompts');
        $container->registerForAutoconfiguration(ResourceProvider::class)->addTag('ajroud_admin.mcp_resources');
        $container->registerForAutoconfiguration(AppsSection::class)->addTag('ajroud_admin.mcp_section');
        $container->addCompilerPass(new AdminPass());
        $container->addCompilerPass(McpModule::mapping());
        $container->addCompilerPass(ChangeModule::mapping());
        OptionalModules::mappings($container);
    }

    public function configure(DefinitionConfigurator $definition): void
    {
        $root = $definition->rootNode();
        $root
            ->children()
                ->scalarNode('title')
                    ->info('Name shown in the sidebar and the browser tab.')
                    ->defaultValue('Admin')
                    ->cannotBeEmpty()
                ->end()
                ->scalarNode('role')
                    ->info('Role required to open the dashboard and every admin without its own role (#[AsAdmin(role: …)]).')
                    ->defaultValue('ROLE_ADMIN')
                    ->cannotBeEmpty()
                ->end()
                ->arrayNode('access')
                    ->info('Roles that open some admins only: role => { view: [admin names], edit: [...], delete: [...], publish: [...] }. "edit" is seeing, creating, changing and running actions; "delete" is seeing and deleting; "publish" is seeing, putting online and taking off (see publishing). The other admins stay closed (see docs/how-to/restrict-access.md).')
                    ->useAttributeAsKey('role')
                    ->arrayPrototype()
                        ->children()
                            ->arrayNode('view')->scalarPrototype()->end()->end()
                            ->arrayNode('edit')->scalarPrototype()->end()->end()
                            ->arrayNode('delete')->scalarPrototype()->end()->end()
                            ->arrayNode('publish')->scalarPrototype()->end()->end()
                        ->end()
                    ->end()
                ->end()
                ->arrayNode('locales')
                    ->info('Languages of the admin interface. The first one is the default. Arabic, Hebrew, Persian and Urdu switch the layout to right-to-left.')
                    ->scalarPrototype()->end()
                    ->defaultValue(['en'])
                    ->requiresAtLeastOneElement()
                ->end()
                ->arrayNode('content_locales')
                    ->info('Languages of translatable content (language tabs in forms). The first one is stored in the entity itself. Default: the interface locales.')
                    ->scalarPrototype()->end()
                    ->defaultValue([])
                ->end()
                ->scalarNode('templates_dir')
                    ->info('Folder under templates/ where the app overrides bundle templates (see docs/concepts/template-resolution.md).')
                    ->defaultValue('admin')
                    ->cannotBeEmpty()
                ->end()
                ->scalarNode('uploads_directory')
                    ->info('Folder under public/ where image fields store files (default FileStorage).')
                    ->defaultValue('uploads')
                    ->cannotBeEmpty()
                ->end()
                ->arrayNode('theme')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('primary')
                            ->info('Brand color as #rrggbb. Used for buttons, links, focus rings and the active menu item.')
                            ->defaultValue('#0d6efd')
                            ->validate()
                                ->ifTrue(static fn (mixed $v): bool => !\is_string($v) || !preg_match('/^#[0-9a-fA-F]{6}$/', $v))
                                ->thenInvalid('theme.primary must be a #rrggbb color, got %s.')
                            ->end()
                        ->end()
                    ->end()
                ->end()
                ->append(McpModule::configuration())
            ->end();
        OptionalModules::configuration($root);
    }

    /**
     * @param array{title: string, role: string, access: array<string, array{view: list<string>, edit: list<string>, delete: list<string>, publish: list<string>}>, locales: non-empty-list<string>, content_locales: list<string>, templates_dir: string, uploads_directory: string, theme: array{primary: string}, mcp: McpConfig} $config
     */
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $container->import('../config/services.php');
        $container->services()->get(AdminSettings::class)->args([
            $config['title'],
            $config['role'],
            $config['locales'],
            $config['templates_dir'],
            $config['theme']['primary'],
            $config['content_locales'] !== [] ? $config['content_locales'] : $config['locales'],
            $config['access'],
        ]);
        $container->services()->get(PublicDirectoryStorage::class)->arg('$directory', $config['uploads_directory']);
        OptionalModules::load($config, $config['mcp']['enabled'], $container);
        if ($config['mcp']['enabled']) {
            McpModule::load($config['mcp'], $config['title'], $container);
        }
    }

    public function prependExtension(ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        // The bundle serves its own CSS, JS and vendored Bootstrap through AssetMapper: no importmap or build step
        // in the host app. Logical paths start with "ajroud-admin/".
        $builder->prependExtensionConfig('framework', [
            'asset_mapper' => ['paths' => [$this->getPath() . '/assets' => 'ajroud-admin']],
            // Rich-text fields are cleaned with this sanitizer on save and on display (what the editor toolbar produces).
            'html_sanitizer' => ['sanitizers' => ['ajroud_admin.rich_text' => [
                'allow_elements' => [
                    'p' => [], 'br' => [], 'h2' => [], 'h3' => [], 'h4' => [], 'strong' => [], 'b' => [], 'em' => [], 'i' => [],
                    'u' => [], 's' => [], 'code' => [], 'pre' => [], 'blockquote' => [], 'hr' => [], 'ul' => [], 'ol' => [], 'li' => [],
                    'a' => ['href', 'target', 'rel'], 'img' => ['src', 'alt', 'width', 'height'],
                ],
                'allow_relative_links' => true,
                'allow_relative_medias' => true,
                'allowed_link_schemes' => ['http', 'https', 'mailto', 'tel'],
                'max_input_length' => -1, // the default, 20,000 bytes, cuts long texts without a message
            ]]],
        ]);
    }
}
