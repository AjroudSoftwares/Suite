<?php

declare(strict_types=1);

namespace App\Module;

use Symfony\Bundle\FrameworkBundle\Routing\RouteLoaderInterface;
use Symfony\Component\Config\Loader\Loader;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use Symfony\Component\Routing\RouteCollection;

/**
 * Loads the attribute routes of every module's src/Controller/ (config/routes.yaml: type "suite_modules"), so adding
 * or removing a module needs no routing change.
 */
#[AutoconfigureTag('routing.loader')]
final class ModuleRouteLoader extends Loader implements RouteLoaderInterface
{
    public function __construct(private readonly Modules $modules)
    {
        parent::__construct();
    }

    public function load(mixed $resource, ?string $type = null): RouteCollection
    {
        $routes = new RouteCollection();
        foreach ($this->modules->all() as $module) {
            $controllers = $module->getPath() . '/src/Controller/';
            if (is_dir($controllers)) {
                $imported = $this->import($controllers, 'attribute');
                \assert($imported instanceof RouteCollection);
                $routes->addCollection($imported);
            }
        }

        return $routes;
    }

    public function supports(mixed $resource, ?string $type = null): bool
    {
        return $type === 'suite_modules';
    }
}
