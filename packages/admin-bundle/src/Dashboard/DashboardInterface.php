<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Dashboard;

/**
 * The app's dashboard: a service implementing this interface (autoconfigured) declares its widgets.
 * See docs/how-to/build-the-dashboard.md. Without one, the dashboard shows an empty state.
 */
interface DashboardInterface
{
    public function build(DashboardBuilder $dashboard): void;
}
