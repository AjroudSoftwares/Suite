<?php

declare(strict_types=1);

namespace App\Backoffice;

use AjroudSoftwares\AdminBundle\Attribute\AsAdmin;
use AjroudSoftwares\AdminBundle\Config\AdminConfig;
use AjroudSoftwares\AdminBundle\Field\Fields;
use AjroudSoftwares\AdminBundle\Resource\Admin;
use App\Entity\Supplier;

/** Suppliers: who the company buys from; their expenses are listed on their page. */
#[AsAdmin(Supplier::class, label: 'admin.resource.supplier', singular: 'admin.resource.supplier_one', icon: 'bi:truck', group: 'admin.group.purchases', order: 44)]
final class SupplierAdmin extends Admin
{
    public function fields(Fields $fields): void
    {
        $fields->text('name')->filterable();
        $fields->email('email');
        $fields->text('phone');
        $fields->text('taxId')->hideOnIndex();
        $fields->url('website')->hideOnIndex();
        $fields->textarea('address')->hideOnIndex();
        $fields->textarea('notes')->hideOnIndex();
        $fields->children('expenses');
    }

    public function configure(AdminConfig $config): void
    {
        $config->importable();
        $config->defaultSort('name', 'ASC');
    }
}
