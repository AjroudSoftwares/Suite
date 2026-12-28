<?php

declare(strict_types=1);

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

use AjroudSoftwares\AdminBundle\Comment\CommentTools;

// Added to config/comments.php when the MCP module is on too.
return static function (ContainerConfigurator $container): void {
    $container->services()->set(CommentTools::class)->autowire()->autoconfigure();
};
