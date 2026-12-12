<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Attribute;

/**
 * Turns a class extending AdminExtension into an extension of an admin you don't own (another bundle's, or the app's
 * from a bundle): its fields() and configure() run after the admin's, and its #[AsAction] methods become actions of
 * that admin. Read when the container is compiled. See docs/how-to/extend-an-admin.md.
 *
 *     #[AsAdminExtension(ClientAdmin::class)]
 *     final class ClientPortalExtension extends AdminExtension
 */
#[\Attribute(\Attribute::TARGET_CLASS)]
final readonly class AsAdminExtension
{
    /**
     * @param class-string $admin    the admin class to extend (a class with #[AsAdmin])
     * @param int          $priority extensions of the same admin run from the highest priority to the lowest
     */
    public function __construct(
        public string $admin,
        public int $priority = 0,
    ) {
    }
}
