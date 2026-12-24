<?php

declare(strict_types=1);

namespace App\Backoffice\CustomFields;

use AjroudSoftwares\AdminBundle\Attribute\AsAdminExtension;
use App\Backoffice\DealAdmin;

#[AsAdminExtension(DealAdmin::class)]
final class DealCustomFields extends CustomFieldsExtension
{
    protected function resource(): string
    {
        return 'deal';
    }
}
