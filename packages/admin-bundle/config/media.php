<?php

declare(strict_types=1);

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

use AjroudSoftwares\AdminBundle\Command\MediaIndexCommand;
use AjroudSoftwares\AdminBundle\Controller\MediaController;
use AjroudSoftwares\AdminBundle\Media\MediaLibrary;
use AjroudSoftwares\AdminBundle\Media\MediaType;
use AjroudSoftwares\AdminBundle\Media\MediaUsage;
use AjroudSoftwares\AdminBundle\Security\MediaVoter;

// Services of the media library, loaded only when ajroud_admin.media is true (OptionalModules::load()).
return static function (ContainerConfigurator $container): void {
    $services = $container->services()
        ->defaults()
            ->autowire()
            ->autoconfigure()
            ->private();

    $services->set(MediaLibrary::class)->public(); // public API: for the site's own pages and code
    $services->set(MediaUsage::class);
    $services->set(MediaType::class);
    $services->set(MediaVoter::class);
    $services->set(MediaController::class)->public()->tag('controller.service_arguments');
    $services->set(MediaIndexCommand::class);
};
