<?php

declare(strict_types=1);

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

use AjroudSoftwares\AdminBundle\Command\DebugCommand;
use AjroudSoftwares\AdminBundle\Command\MakeCommand;
use AjroudSoftwares\AdminBundle\Config\AdminSettings;
use AjroudSoftwares\AdminBundle\Controller\ActionController;
use AjroudSoftwares\AdminBundle\Controller\CrudController;
use AjroudSoftwares\AdminBundle\Controller\ExportController;
use AjroudSoftwares\AdminBundle\Controller\ImportController;
use AjroudSoftwares\AdminBundle\Controller\InlineEditController;
use AjroudSoftwares\AdminBundle\Export\CsvExporter;
use AjroudSoftwares\AdminBundle\Export\ProfileExporter;
use AjroudSoftwares\AdminBundle\Import\CsvImporter;
use AjroudSoftwares\AdminBundle\Import\ImportHistory;
use AjroudSoftwares\AdminBundle\Import\ImportRunner;
use AjroudSoftwares\AdminBundle\Import\ProfileStore;
use AjroudSoftwares\AdminBundle\Import\ImportUndo;
use AjroudSoftwares\AdminBundle\Import\LineImporter;
use AjroudSoftwares\AdminBundle\Import\PresetProfileStore;
use AjroudSoftwares\AdminBundle\Import\ProfilePresets;
use AjroudSoftwares\AdminBundle\Import\SessionExchangeStore;
use AjroudSoftwares\AdminBundle\Import\ValueReader;
use AjroudSoftwares\AdminBundle\Controller\DashboardController;
use AjroudSoftwares\AdminBundle\Dashboard\WidgetRenderer;
use AjroudSoftwares\AdminBundle\Datagrid\FilterApplier;
use AjroudSoftwares\AdminBundle\Datagrid\ListQuery;
use AjroudSoftwares\AdminBundle\EventListener\LocaleListener;
use AjroudSoftwares\AdminBundle\Field\FieldGuesser;
use AjroudSoftwares\AdminBundle\Block\BlockRenderer;
use AjroudSoftwares\AdminBundle\Block\Blocks;
use AjroudSoftwares\AdminBundle\Form\AutocompleteOptions;
use AjroudSoftwares\AdminBundle\Form\AutocompleteType;
use AjroudSoftwares\AdminBundle\Form\CrudFormFactory;
use AjroudSoftwares\AdminBundle\Form\BlocksType;
use AjroudSoftwares\AdminBundle\Form\ListType;
use AjroudSoftwares\AdminBundle\Form\RecordSaver;
use AjroudSoftwares\AdminBundle\Form\RichTextType;
use AjroudSoftwares\AdminBundle\Form\TranslationFields;
use AjroudSoftwares\AdminBundle\Form\UploadFields;
use AjroudSoftwares\AdminBundle\Upload\FileStorage;
use AjroudSoftwares\AdminBundle\Upload\PublicDirectoryStorage;
use AjroudSoftwares\AdminBundle\Upload\RecordFiles;
use AjroudSoftwares\AdminBundle\Mcp\McpRouteLoader;
use AjroudSoftwares\AdminBundle\Menu\MenuBuilder;
use AjroudSoftwares\AdminBundle\Moderation\ModerationCounts;
use AjroudSoftwares\AdminBundle\Resource\ResourceRegistry;
use AjroudSoftwares\AdminBundle\Routing\AdminRouteLoader;
use AjroudSoftwares\AdminBundle\Routing\AdminUrls;
use AjroudSoftwares\AdminBundle\Security\AdminVoter;
use AjroudSoftwares\AdminBundle\Translation\GedmoTranslatableAdapter;
use AjroudSoftwares\AdminBundle\Translation\NullTranslatableAdapter;
use AjroudSoftwares\AdminBundle\Translation\TranslatableAdapter;
use AjroudSoftwares\AdminBundle\Twig\AdminExtension;
use AjroudSoftwares\AdminBundle\Twig\CrudExtension;
use AjroudSoftwares\AdminBundle\Twig\IconRenderer;
use AjroudSoftwares\AdminBundle\Twig\LabelTranslator;
use AjroudSoftwares\AdminBundle\Twig\PublishingExtension;
use AjroudSoftwares\AdminBundle\Twig\ContentExtension;
use AjroudSoftwares\AdminBundle\Twig\TemplateResolver;
use AjroudSoftwares\AdminBundle\Twig\ValueFormatter;
use Gedmo\Translatable\TranslatableListener;

// Every service is listed explicitly (no resource scanning): the container is the map of the bundle.
return static function (ContainerConfigurator $container): void {
    $services = $container->services()
        ->defaults()
            ->autowire()
            ->autoconfigure()
            ->private();

    // Configuration. Arguments set by AjroudAdminBundle::loadExtension() from the ajroud_admin config.
    $services->set(AdminSettings::class);

    // Admins: metadata and the admin locator are injected by AdminPass from the #[AsAdmin] services.
    $services->set(ResourceRegistry::class)
        ->arg('$metadata', [])
        ->arg('$admins', abstract_arg('admin service locator, set by AdminPass'));
    $services->set(FieldGuesser::class);
    $services->set(ListQuery::class);
    $services->set(FilterApplier::class);
    $services->set(CrudFormFactory::class);
    $services->set(AdminVoter::class);

    // Translatable fields: Gedmo when installed, otherwise none. Alias TranslatableAdapter to your own implementation
    // to support another translation system.
    $services->set(NullTranslatableAdapter::class);
    if (class_exists(TranslatableListener::class)) {
        $services->set(GedmoTranslatableAdapter::class);
    }
    $services->alias(TranslatableAdapter::class, class_exists(TranslatableListener::class) ? GedmoTranslatableAdapter::class : NullTranslatableAdapter::class);
    $services->set(TranslationFields::class);
    $services->set(RichTextType::class);
    $services->set(ListType::class);
    $services->set(Blocks::class)->arg('$sanitizer', service('html_sanitizer.sanitizer.ajroud_admin.rich_text'));
    $services->set(BlocksType::class);
    $services->set(BlockRenderer::class);

    // Image fields: files go through FileStorage. Alias it to your own service to store them elsewhere.
    $services->set(PublicDirectoryStorage::class)
        ->arg('$publicDir', param('kernel.project_dir') . '/public')
        ->arg('$directory', 'uploads'); // set from ajroud_admin.uploads_directory
    $services->alias(FileStorage::class, PublicDirectoryStorage::class);
    $services->set(UploadFields::class);
    $services->set(RecordFiles::class)->public(); // public API: for code of the app that deletes records
    $services->set(RecordSaver::class);
    $services->set(AutocompleteOptions::class);
    $services->set(AutocompleteType::class);

    // Dashboard: the app's DashboardInterface service (tagged by autoconfiguration) declares the widgets.
    $services->set(WidgetRenderer::class)
        ->arg('$dashboards', tagged_iterator('ajroud_admin.dashboard'));

    // Layout and rendering.
    $services->set(MenuBuilder::class);
    $services->set(TemplateResolver::class);
    $services->set(LabelTranslator::class);
    $services->set(ValueFormatter::class);
    $services->set(IconRenderer::class)
        ->arg('$directories', [
            param('kernel.project_dir') . '/assets/icons',
            \dirname(__DIR__) . '/icons',
        ]);
    $services->set(AdminExtension::class)
        // Not autowirable by class; absent when the security bundle is not installed.
        ->arg('$logoutUrls', service('security.logout_url_generator')->nullOnInvalid());
    $services->set(CrudExtension::class);
    $services->set(PublishingExtension::class);
    $services->set(ModerationCounts::class);
    $services->set(ContentExtension::class);
    $services->set(LocaleListener::class);

    // HTTP and console entry points.
    $services->set(AdminRouteLoader::class)->tag('routing.loader');
    $services->set(McpRouteLoader::class)->tag('routing.loader'); // no routes while the MCP module is off (config/mcp.php)
    $services->set(AdminUrls::class)->public(); // public API: injected by apps
    $services->set(DashboardController::class)->public()->tag('controller.service_arguments');
    $services->set(CrudController::class)->public()->tag('controller.service_arguments');
    $services->set(ActionController::class)->public()->tag('controller.service_arguments');
    $services->set(InlineEditController::class)->public()->tag('controller.service_arguments');
    $services->set(ImportController::class)->public()->tag('controller.service_arguments');
    $services->set(ExportController::class)->public()->tag('controller.service_arguments');
    $services->set(ProfileExporter::class);
    $services->set(CsvExporter::class);
    $services->set(CsvImporter::class);
    $services->set(LineImporter::class);
    $services->set(ImportRunner::class);
    $services->set(ValueReader::class);
    $services->set(ImportUndo::class);
    $services->set(SessionExchangeStore::class);
    $services->alias(ProfileStore::class, SessionExchangeStore::class);
    $services->alias(ImportHistory::class, SessionExchangeStore::class);
    $services->set(ProfilePresets::class)->arg('$providers', tagged_iterator('ajroud_admin.profile_preset'));
    $services->set(PresetProfileStore::class)->decorate(ProfileStore::class)->arg('$inner', service('.inner'));
    $services->set(DebugCommand::class);
    $services->set(MakeCommand::class);
};
