<?php

declare(strict_types=1);

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

use AjroudSoftwares\AdminBundle\Command\PublishingInitCommand;
use AjroudSoftwares\AdminBundle\Command\PublishingRunCommand;
use AjroudSoftwares\AdminBundle\Controller\HistoryController;
use AjroudSoftwares\AdminBundle\Controller\PreviewController;
use AjroudSoftwares\AdminBundle\Controller\PublishingController;
use AjroudSoftwares\AdminBundle\Controller\ScheduleController;
use AjroudSoftwares\AdminBundle\Publishing\ApprovalGuard;
use AjroudSoftwares\AdminBundle\Publishing\Comparison;
use AjroudSoftwares\AdminBundle\Publishing\LiveCondition;
use AjroudSoftwares\AdminBundle\Publishing\LiveGuard;
use AjroudSoftwares\AdminBundle\Publishing\PlaceLabels;
use AjroudSoftwares\AdminBundle\Publishing\PreviewLinks;
use AjroudSoftwares\AdminBundle\Publishing\PreviewListener;
use AjroudSoftwares\AdminBundle\Publishing\Publications;
use AjroudSoftwares\AdminBundle\Publishing\PublishingFields;
use AjroudSoftwares\AdminBundle\Publishing\PublishRight;
use AjroudSoftwares\AdminBundle\Publishing\RecordChanges;
use AjroudSoftwares\AdminBundle\Publishing\RecordStates;
use AjroudSoftwares\AdminBundle\Publishing\ReviewNotes;
use AjroudSoftwares\AdminBundle\Publishing\RevisionRecorder;
use AjroudSoftwares\AdminBundle\Publishing\RevisionRestorer;
use AjroudSoftwares\AdminBundle\Publishing\Revisions;
use AjroudSoftwares\AdminBundle\Publishing\RevisionStore;
use AjroudSoftwares\AdminBundle\Publishing\Schedules;
use AjroudSoftwares\AdminBundle\Publishing\Snapshots;
use AjroudSoftwares\AdminBundle\Publishing\Transitions;
use AjroudSoftwares\AdminBundle\Publishing\Workflows;

// Services of the publishing module, loaded only when ajroud_admin.publishing is true (PublishingModule::load()).
return static function (ContainerConfigurator $container): void {
    $services = $container->services()
        ->defaults()
            ->autowire()
            ->autoconfigure()
            ->private();

    $services->set(Workflows::class)->arg('$workflows', tagged_locator('workflow', 'name'));
    $services->set(PlaceLabels::class);
    $services->set(PublishingFields::class);
    $services->set(LiveCondition::class);
    $services->set(RecordStates::class);
    $services->set(PublishRight::class);
    $services->set(Transitions::class);
    $services->set(RecordChanges::class);
    $services->set(LiveGuard::class);
    $services->set(ReviewNotes::class);
    $services->set(ApprovalGuard::class);
    $services->set(Publications::class)->public(); // public API: for the site's own pages
    $services->set(Snapshots::class);
    $services->set(RevisionStore::class);
    $services->set(RevisionRecorder::class);
    $services->set(RevisionRestorer::class);
    $services->set(Revisions::class)->public(); // public API: for the app's own code
    $services->set(Comparison::class);
    $services->set(PreviewLinks::class)->public(); // public API: for the site's own pages
    $services->set(PreviewListener::class);
    $services->set(PreviewController::class)->public()->tag('controller.service_arguments');
    $services->set(HistoryController::class)->public()->tag('controller.service_arguments');
    $services->set(PublishingController::class)->public()->tag('controller.service_arguments');
    $services->set(PublishingInitCommand::class);
    $services->set(Schedules::class)->public(); // public API: for a scheduler of the app
    $services->set(ScheduleController::class)->public()->tag('controller.service_arguments');
    $services->set(PublishingRunCommand::class);
};
