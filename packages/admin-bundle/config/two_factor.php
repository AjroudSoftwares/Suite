<?php

declare(strict_types=1);

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

use AjroudSoftwares\AdminBundle\Command\TwoFactorResetCommand;
use AjroudSoftwares\AdminBundle\Controller\TwoFactorController;
use AjroudSoftwares\AdminBundle\TwoFactor\Enrolments;
use AjroudSoftwares\AdminBundle\TwoFactor\PendingAccess;
use AjroudSoftwares\AdminBundle\TwoFactor\SecondStep;
use AjroudSoftwares\AdminBundle\TwoFactor\TwoFactorListener;

// Services of the two-factor login, loaded only when ajroud_admin.two_factor is not false (OptionalModules::load()).
return static function (ContainerConfigurator $container): void {
    $services = $container->services()
        ->defaults()
            ->autowire()
            ->autoconfigure()
            ->private()
            ->bind('bool $required', '%ajroud_admin.two_factor.required%');

    $services->set(Enrolments::class)->arg('$secret', '%kernel.secret%');
    $services->set(SecondStep::class)->arg('$firewalls', service('security.firewall.map'));
    $services->set(TwoFactorListener::class);
    $services->set(TwoFactorController::class)->public()->tag('controller.service_arguments');
    $services->set(TwoFactorResetCommand::class);
    $services->set(PendingAccess::class)->decorate('security.access.decision_manager')->arg('$inner', service('.inner'));
};
