<?php

declare(strict_types=1);

namespace App\Backoffice\CustomFields;

use AjroudSoftwares\AdminBundle\Attribute\AsAdminExtension;
use App\Backoffice\ClientAdmin;

#[AsAdminExtension(ClientAdmin::class)]
final class ClientCustomFields extends CustomFieldsExtension
{
    protected function resource(): string
    {
        return 'prospect';
    }
}
