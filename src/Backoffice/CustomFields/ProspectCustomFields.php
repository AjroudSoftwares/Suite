<?php

declare(strict_types=1);

namespace App\Backoffice\CustomFields;

use AjroudSoftwares\AdminBundle\Attribute\AsAdminExtension;
use App\Backoffice\ProspectAdmin;

#[AsAdminExtension(ProspectAdmin::class)]
final class ProspectCustomFields extends CustomFieldsExtension
{
    protected function resource(): string
    {
        return 'prospect';
    }
}
