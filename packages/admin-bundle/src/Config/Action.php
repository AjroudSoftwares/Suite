<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Config;

/**
 * The pages every admin has. Each one is a route (ajroud_admin_<name>_<action>) and a security attribute.
 * Autocomplete is the JSON search used by relation fields with ->autocomplete(); it follows the list's access.
 */
enum Action: string
{
    case Index = 'index';
    case New = 'new';
    case Edit = 'edit';
    case Detail = 'detail';
    case Delete = 'delete';
    case Autocomplete = 'autocomplete';
}
