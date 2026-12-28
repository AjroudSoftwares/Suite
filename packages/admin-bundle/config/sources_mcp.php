<?php

declare(strict_types=1);

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

use AjroudSoftwares\AdminBundle\Source\SourceTools;

// Added to config/sources.php when the MCP module is on too.
return static function (ContainerConfigurator $container): void {
    $container->services()->set(SourceTools::class)->autowire()->autoconfigure();
};
