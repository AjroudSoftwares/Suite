<?php

declare(strict_types=1);

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

use AjroudSoftwares\AdminBundle\Controller\SourceController;
use AjroudSoftwares\AdminBundle\Source\SourceCheck;
use AjroudSoftwares\AdminBundle\Source\SourceEditor;
use AjroudSoftwares\AdminBundle\Source\Sources;

// Services of the sources module, loaded only when ajroud_admin.sources is true (SourceModule::load()).
return static function (ContainerConfigurator $container): void {
    $services = $container->services()
        ->defaults()
            ->autowire()
            ->autoconfigure()
            ->private();

    $services->set(Sources::class)->public() // public API: for the site's own pages
        ->arg('$sanitizer', service('html_sanitizer.sanitizer.ajroud_admin.rich_text'));
    $services->set(SourceEditor::class);
    $services->set(SourceCheck::class);
    $services->set(SourceController::class)->public()->tag('controller.service_arguments');
};
