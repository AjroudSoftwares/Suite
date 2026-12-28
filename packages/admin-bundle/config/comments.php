<?php

declare(strict_types=1);

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

use AjroudSoftwares\AdminBundle\Comment\CommentAccess;
use AjroudSoftwares\AdminBundle\Comment\Comments;
use AjroudSoftwares\AdminBundle\Controller\CommentController;

// Services of the comments module, loaded only when ajroud_admin.comments is true (OptionalModules::load()).
return static function (ContainerConfigurator $container): void {
    $services = $container->services()
        ->defaults()
            ->autowire()
            ->autoconfigure()
            ->private();

    $services->set(CommentAccess::class);
    $services->set(Comments::class);
    $services->set(CommentController::class)->public()->tag('controller.service_arguments');
};
