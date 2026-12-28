<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Mcp;

use AjroudSoftwares\AdminBundle\Mcp\Apps\AppsController;
use AjroudSoftwares\AdminBundle\Mcp\OAuth\ConsentController;
use AjroudSoftwares\AdminBundle\Mcp\OAuth\MetadataController;
use AjroudSoftwares\AdminBundle\Mcp\OAuth\TokenController;
use AjroudSoftwares\AdminBundle\Mcp\Server\McpController;
use Symfony\Component\Config\Loader\Loader;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;

/**
 * Routes of the MCP module: the endpoint and its OAuth server, imported without prefix (type "ajroud_admin_mcp"), and
 * the "AI apps" page, added to the admin's own routes. None when the module is off.
 *
 * @internal
 */
final class McpRouteLoader extends Loader
{
    public const string TYPE = 'ajroud_admin_mcp';
    public const string ENDPOINT = 'ajroud_admin_mcp';
    public const string REGISTER = 'ajroud_admin_mcp_register';
    public const string AUTHORIZE = 'ajroud_admin_mcp_authorize';
    public const string TOKEN = 'ajroud_admin_mcp_token';
    public const string REVOKE = 'ajroud_admin_mcp_revoke';
    public const string PROTECTED_RESOURCE = 'ajroud_admin_mcp_protected_resource';
    public const string SERVER_METADATA = 'ajroud_admin_mcp_server_metadata';
    public const string APPS = 'ajroud_admin_mcp_apps';

    public function __construct(private readonly ?McpSettings $settings = null)
    {
        parent::__construct();
    }

    public function load(mixed $resource, ?string $type = null): RouteCollection
    {
        return $this->settings !== null ? self::serverRoutes($this->settings->path) : new RouteCollection();
    }

    public function supports(mixed $resource, ?string $type = null): bool
    {
        return $type === self::TYPE;
    }

    public static function serverRoutes(string $path): RouteCollection
    {
        $routes = new RouteCollection();
        // Before any route of the app that would also match the path.
        $routes->add(self::ENDPOINT, self::route($path, McpController::class, ['POST', 'GET', 'DELETE']), 10);
        $routes->add(self::REGISTER, self::route('/oauth/register', TokenController::class . '::register', ['POST']));
        $routes->add(self::AUTHORIZE, self::route('/oauth/authorize', ConsentController::class, ['GET', 'POST']));
        $routes->add(self::TOKEN, self::route('/oauth/token', TokenController::class . '::token', ['POST']));
        $routes->add(self::REVOKE, self::route('/oauth/revoke', TokenController::class . '::revoke', ['POST']));
        $suffix = ['suffix' => '(/.*)?'];
        $routes->add(self::PROTECTED_RESOURCE, self::route('/.well-known/oauth-protected-resource{suffix}', MetadataController::class . '::resource', ['GET'])->setDefault('suffix', '')->setRequirements($suffix));
        $routes->add(self::SERVER_METADATA, self::route('/.well-known/oauth-authorization-server{suffix}', MetadataController::class . '::server', ['GET'])->setDefault('suffix', '')->setRequirements($suffix));
        $routes->add('ajroud_admin_mcp_openid_configuration', self::route('/.well-known/openid-configuration', MetadataController::class . '::server', ['GET']));

        return $routes;
    }

    /** The page listing the connected apps, below the admin's prefix. */
    public static function pageRoutes(string $page): RouteCollection
    {
        $routes = new RouteCollection();
        $routes->add(self::APPS, self::route($page, AppsController::class . '::index', ['GET']));
        $routes->add(self::APPS . '_permissions', self::route($page . '/permissions', AppsController::class . '::permissions', ['POST']));
        $routes->add(self::APPS . '_revoke', self::route($page . '/{id}/revoke', AppsController::class . '::revoke', ['POST'])->setRequirement('id', '\d+'));
        $routes->add(self::APPS . '_discard', self::route($page . '/changes/{id}/discard', AppsController::class . '::discard', ['POST'])->setRequirement('id', '\d+'));

        return $routes;
    }

    /** @param list<string> $methods */
    private static function route(string $path, string $controller, array $methods): Route
    {
        return new Route($path, ['_controller' => $controller], methods: $methods);
    }
}
