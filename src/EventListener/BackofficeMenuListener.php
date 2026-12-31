<?php

declare(strict_types=1);

namespace App\EventListener;

use AjroudSoftwares\AdminBundle\Event\BuildMenuEvent;
use AjroudSoftwares\AdminBundle\Menu\MenuItem;
use App\Security\Voter\CalendarVoter;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

/**
 * Sidebar entries of the admin (/admin) besides the admins themselves: the settings pages (own controllers), the VAT
 * summary and the pipeline board.
 */
#[AsEventListener]
final class BackofficeMenuListener
{
    public function __invoke(BuildMenuEvent $event): void
    {
        foreach ([
            ['admin.menu.notifications', 'notifications', 'bi:bell'],
            ['admin.menu.migrations', 'admin_migrations', 'bi:database'],
            ['admin.menu.billing', 'admin_billing_settings', 'bi:receipt'],
            ['admin.menu.deal_stages', 'admin_deal_stages', 'bi:kanban'],
            ['admin.menu.email_texts', 'admin_email_texts', 'bi:envelope-paper'],
            ['admin.menu.backups', 'admin_backups', 'bi:cloud-arrow-up'],
            ['admin.menu.licence', 'admin_licence', 'bi:patch-check'],
            ['admin.menu.files', 'admin_file_manager_index', 'bi:folder'],
            ['admin.menu.logs', 'admin_log_viewer', 'bi:journal-code'],
            ['admin.menu.translations', 'admin_translation_report', 'bi:translate'],
        ] as [$label, $route, $icon]) {
            $event->addToSection('admin.group.settings', MenuItem::route($label, $route, icon: $icon)->withRole('ROLE_ADMIN'));
        }
        $event->addToSection('admin.group.sales', MenuItem::route('admin.menu.calendar', 'admin_calendar', icon: 'bi:calendar3')->withRole(CalendarVoter::ATTRIBUTE));
        $event->addToSection('admin.group.sales', MenuItem::route('admin.menu.pipeline', 'admin_pipeline', icon: 'bi:kanban')->withRole('ADMIN_DEAL_INDEX'));
        $event->addToSection('admin.group.sales', MenuItem::route('admin.menu.performance', 'admin_sales_performance', icon: 'bi:graph-up-arrow')->withRole('ADMIN_DEAL_INDEX'));
        $event->addToSection('admin.group.sales', MenuItem::route('admin.menu.duplicates', 'admin_duplicates', icon: 'bi:people')->withRole('ROLE_ADMIN'));
        $event->addToSection('admin.group.billing', MenuItem::route('admin.menu.reports', 'admin_reports', icon: 'bi:bar-chart-line')->withRole('ADMIN_INVOICE_INDEX'));
        $event->addToSection('admin.group.billing', MenuItem::route('admin.menu.vat', 'admin_vat', icon: 'bi:percent')->withRole('ADMIN_EXPENSE_INDEX'));
    }
}
