<?php

declare(strict_types=1);

namespace App\EventListener;

use AjroudSoftwares\AdminBundle\Event\BuildMenuEvent;
use AjroudSoftwares\AdminBundle\Menu\MenuItem;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

#[AsEventListener]
final class AdminMenuListener
{
    public function __invoke(BuildMenuEvent $event): void
    {
        // Your own page, in the section of an admin group (#[AsAdmin(group: 'Content')]).
        $event->addToSection('Content', MenuItem::route('Statistics', 'app_admin_statistics', icon: 'bi:graph-up')->withRole('ROLE_ADMIN'));

        // A new titled section; it disappears when the user can see none of its links.
        $event->add(MenuItem::section('Links', [
            MenuItem::url('Website', 'https://example.com', icon: 'bi:globe'),
        ]));

        // Shown only to users with this role.
        $event->add(MenuItem::route('Settings', 'app_admin_settings', icon: 'bi:gear')->withRole('ROLE_SUPER_ADMIN'));
    }
}
