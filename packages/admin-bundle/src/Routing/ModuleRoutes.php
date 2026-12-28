<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Routing;

use AjroudSoftwares\AdminBundle\Controller\CommentController;
use AjroudSoftwares\AdminBundle\Controller\EditingController;
use AjroudSoftwares\AdminBundle\Controller\HistoryController;
use AjroudSoftwares\AdminBundle\Controller\MediaController;
use AjroudSoftwares\AdminBundle\Controller\PreviewController;
use AjroudSoftwares\AdminBundle\Controller\PublishingController;
use AjroudSoftwares\AdminBundle\Controller\ScheduleController;
use AjroudSoftwares\AdminBundle\Controller\SourceController;
use AjroudSoftwares\AdminBundle\Controller\TwoFactorController;
use AjroudSoftwares\AdminBundle\Resource\ResourceMetadata;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;

/**
 * The routes an optional module adds to every admin; they answer 404 for an admin that does not use it.
 *
 * @internal
 */
final class ModuleRoutes
{
    /** Module => name, path, methods, controller. */
    private const array ROUTES = [
        'publishing' => [
            ['transition', '/{id}/transition', ['POST'], PublishingController::class . '::transition'],
            ['schedule', '/{id}/schedule', ['POST'], ScheduleController::class],
            ['discard', '/change/{change}/discard', ['POST'], PublishingController::class . '::discard'],
            ['history', '/{id}/history', ['GET'], HistoryController::class],
            ['preview', '/{id}/preview', ['GET'], PreviewController::class],
        ],
        'editing' => [
            ['editing_new', '/new/editing', ['POST'], EditingController::class],
            ['editing', '/{id}/editing', ['POST'], EditingController::class],
        ],
        'sources' => [
            ['source_new', '/{id}/source', ['GET', 'POST'], SourceController::class],
            ['source', '/{id}/source/{number}', ['GET', 'POST'], SourceController::class],
        ],
        'comments' => [
            ['comments', '/{id}/comments', ['POST'], CommentController::class],
        ],
    ];

    public static function media(): RouteCollection
    {
        $routes = new RouteCollection();
        $routes->add(AdminRouteLoader::MEDIA, new Route('/media-library', ['_controller' => MediaController::class . '::index'], methods: ['GET', 'POST']));
        $routes->add(AdminRouteLoader::MEDIA . '_pick', new Route('/media-library/pick', ['_controller' => MediaController::class . '::pick'], methods: ['GET']));
        $routes->add(AdminRouteLoader::MEDIA . '_edit', new Route('/media-library/{id}', ['_controller' => MediaController::class . '::edit'], requirements: ['id' => '\d+'], methods: ['GET', 'POST']));

        return $routes;
    }

    public static function twoFactor(): RouteCollection
    {
        $routes = new RouteCollection();
        $routes->add(AdminRouteLoader::TWO_FACTOR, new Route('/two-factor', ['_controller' => TwoFactorController::class], methods: ['GET', 'POST']));

        return $routes;
    }

    public static function of(string $module, ResourceMetadata $metadata): RouteCollection
    {
        $routes = new RouteCollection();
        foreach (self::ROUTES[$module] ?? [] as [$name, $path, $methods, $controller]) {
            $routes->add($metadata->routePrefix() . $name, new Route(
                '/' . $metadata->name . $path,
                ['_controller' => $controller, '_admin' => $metadata->name],
                requirements: ['id' => '[^/]+', 'change' => '\d+', 'number' => '\d+'],
                methods: $methods,
            ));
        }

        return $routes;
    }
}
