<?php

declare(strict_types=1);

namespace App\EventListener;

use AjroudSoftwares\AdminBundle\Event\BuildMenuEvent;
use AjroudSoftwares\AdminBundle\Menu\MenuItem;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

/**
 * Sidebar entries of the admin (/admin) besides the admins themselves: the settings pages (own controllers), the VAT
 * summary, the pipeline board and the RSS reading space.
 */
#[AsEventListener]
final class BackofficeMenuListener
{
    public function __invoke(BuildMenuEvent $event): void
    {
        foreach ([
            ['admin.menu.notifications', 'notifications', 'bi:bell'],
            ['admin.menu.migrations', 'admin_migrations', 'bi:database'],
            ['admin.menu.backups', 'admin_backups', 'bi:cloud-arrow-up'],
            ['admin.menu.licence', 'admin_licence', 'bi:patch-check'],
            ['admin.menu.files', 'admin_file_manager_index', 'bi:folder'],
            ['admin.menu.logs', 'admin_log_viewer', 'bi:journal-code'],
            ['admin.menu.translations', 'admin_translation_report', 'bi:translate'],
        ] as [$label, $route, $icon]) {
            $event->addToSection('admin.group.settings', MenuItem::route($label, $route, icon: $icon)->withRole('ROLE_ADMIN'));
        }
        $event->addToSection('admin.group.sales', MenuItem::route('admin.menu.pipeline', 'admin_pipeline', icon: 'bi:kanban')->withRole('ROLE_ADMIN'));
        $event->addToSection('admin.group.billing', MenuItem::route('admin.menu.vat', 'admin_vat', icon: 'bi:percent')->withRole('ROLE_ADMIN'));
        $event->addToSection('admin.group.feeds', MenuItem::route('admin.menu.my_space', 'main_feed_index', icon: 'bi:rocket-takeoff'));
    }
}
