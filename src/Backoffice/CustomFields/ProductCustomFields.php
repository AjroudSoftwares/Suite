<?php

declare(strict_types=1);

namespace App\Backoffice\CustomFields;

use AjroudSoftwares\AdminBundle\Attribute\AsAdminExtension;
use App\Backoffice\ProductAdmin;

#[AsAdminExtension(ProductAdmin::class)]
final class ProductCustomFields extends CustomFieldsExtension
{
    protected function resource(): string
    {
        return 'product';
    }
}
