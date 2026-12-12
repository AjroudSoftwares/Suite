<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Resource;

use AjroudSoftwares\AdminBundle\Config\AdminConfig;
use AjroudSoftwares\AdminBundle\Field\Fields;

/**
 * Base class of an admin extension (#[AsAdminExtension]): adds fields, settings and actions to an admin without
 * changing its class. Typical use: an optional bundle or module adding its own button to an app's admin.
 * Every method is optional. Actions are public methods with #[AsAction], called on the extension.
 */
abstract class AdminExtension
{
    /** Runs after the admin's fields(): add, change or remove fields. */
    public function fields(Fields $fields): void
    {
    }

    /** Runs after the admin's configure(). */
    public function configure(AdminConfig $config): void
    {
    }
}
