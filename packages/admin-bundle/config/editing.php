<?php

declare(strict_types=1);

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

use AjroudSoftwares\AdminBundle\Controller\EditingController;
use AjroudSoftwares\AdminBundle\Editing\EditSessions;
use AjroudSoftwares\AdminBundle\Editing\OpenForms;

// Services of the editing module, loaded only when ajroud_admin.editing is true (EditingModule::load()).
return static function (ContainerConfigurator $container): void {
    $services = $container->services()
        ->defaults()
            ->autowire()
            ->autoconfigure()
            ->private();

    $services->set(OpenForms::class);
    $services->set(EditSessions::class);
    $services->set(EditingController::class)->public()->tag('controller.service_arguments');
};
