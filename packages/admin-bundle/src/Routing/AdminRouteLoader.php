<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Routing;

use AjroudSoftwares\AdminBundle\Config\Action;
use AjroudSoftwares\AdminBundle\Controller\ActionController;
use AjroudSoftwares\AdminBundle\Controller\CrudController;
use AjroudSoftwares\AdminBundle\Controller\DashboardController;
use AjroudSoftwares\AdminBundle\Controller\ExportController;
use AjroudSoftwares\AdminBundle\Controller\ImportController;
use AjroudSoftwares\AdminBundle\Controller\InlineEditController;
use AjroudSoftwares\AdminBundle\Resource\ResourceMetadata;
use AjroudSoftwares\AdminBundle\Resource\ResourceRegistry;
use Symfony\Component\Config\Loader\Loader;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;

/**
 * Generates every admin route. The app imports it once, with the prefix of its choice:
 *
 *     # config/routes/ajroud_admin.yaml
 *     ajroud_admin:
 *         resource: .
 *         type: ajroud_admin
 *         prefix: /admin
 *
 * The dashboard, then five routes per admin (reference: docs/reference/routes.md).
 */
final class AdminRouteLoader extends Loader
{
    public const string TYPE = 'ajroud_admin';
    public const string DASHBOARD = 'ajroud_admin_dashboard';
    public const string WIDGET = 'ajroud_admin_widget';

    public function __construct(private readonly ResourceRegistry $registry)
    {
        parent::__construct();
    }

    public function load(mixed $resource, ?string $type = null): RouteCollection
    {
        $routes = new RouteCollection();
        $routes->add(self::DASHBOARD, new Route('/', ['_controller' => DashboardController::class], methods: ['GET']));
        $routes->add(self::WIDGET, new Route('/widget/{name}', ['_controller' => DashboardController::class . '::widget'], requirements: ['name' => '[a-z0-9_-]+'], methods: ['GET']));
        foreach ($this->registry->all() as $metadata) {
            $routes->addCollection(self::routesFor($metadata));
        }

        return $routes;
    }

    public function supports(mixed $resource, ?string $type = null): bool
    {
        return $type === self::TYPE;
    }

    /** The routes of one admin. "new" and "autocomplete" come before "detail", so they are not read as an id. */
    public static function routesFor(ResourceMetadata $metadata): RouteCollection
    {
        $routes = new RouteCollection();
        $base = '/' . $metadata->name;
        $definitions = [
            [Action::Index, '', ['GET']],
            [Action::New, '/new', ['GET', 'POST']],
            [Action::Autocomplete, '/autocomplete', ['GET']],
            [Action::Detail, '/{id}', ['GET']],
            [Action::Edit, '/{id}/edit', ['GET', 'POST']],
            [Action::Delete, '/{id}/delete', ['GET', 'POST']],
        ];
        // Custom actions (#[AsAction], and the built-in "delete-selected"), the CSV export and import, before /{id}.
        $routes->add($metadata->routePrefix() . 'action', new Route(
            $base . '/action/{action}',
            ['_controller' => ActionController::class . '::run', '_admin' => $metadata->name],
            requirements: ['action' => '[a-z0-9-]+'],
            methods: ['GET', 'POST'],
        ));
        $routes->add($metadata->routePrefix() . 'export', new Route(
            $base . '/export',
            ['_controller' => ActionController::class . '::export', '_admin' => $metadata->name],
            methods: ['GET'],
        ));
        $routes->add($metadata->routePrefix() . 'export_custom', new Route(
            $base . '/export/custom',
            ['_controller' => ExportController::class, '_admin' => $metadata->name],
            methods: ['GET', 'POST'],
        ));
        $routes->add($metadata->routePrefix() . 'import', new Route(
            $base . '/import',
            ['_controller' => ImportController::class, '_admin' => $metadata->name],
            methods: ['GET', 'POST'],
        ));
        // Inline editing of one field from the list (Field::editableInList()).
        $routes->add($metadata->routePrefix() . 'field', new Route(
            $base . '/{id}/field/{field}',
            ['_controller' => InlineEditController::class, '_admin' => $metadata->name],
            requirements: ['id' => '[^/]+', 'field' => '[A-Za-z0-9_]+'],
            methods: ['GET', 'POST'],
        ));
        foreach ($definitions as [$action, $path, $methods]) {
            $routes->add($metadata->routeName($action), new Route(
                $base . $path,
                ['_controller' => CrudController::class . '::' . $action->value, '_admin' => $metadata->name],
                requirements: ['id' => '[^/]+'],
                methods: $methods,
            ));
        }

        return $routes;
    }
}
