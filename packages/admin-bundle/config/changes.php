<?php

declare(strict_types=1);

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

use AjroudSoftwares\AdminBundle\Change\HeldChanges;

// Changes held for a person: loaded by the MCP and publishing modules.
return static function (ContainerConfigurator $container): void {
    $container->services()->defaults()->autowire()->autoconfigure()->private()
        ->set(HeldChanges::class);
};
