<?php

declare(strict_types=1);

namespace App\Backoffice\CustomFields;

use AjroudSoftwares\AdminBundle\Attribute\AsAdminExtension;
use App\Backoffice\SupplierAdmin;

#[AsAdminExtension(SupplierAdmin::class)]
final class SupplierCustomFields extends CustomFieldsExtension
{
    protected function resource(): string
    {
        return 'supplier';
    }
}
