<?php

declare(strict_types=1);

namespace App\Backoffice;

use AjroudSoftwares\AdminBundle\Attribute\AsAdmin;
use AjroudSoftwares\AdminBundle\Config\AdminConfig;
use AjroudSoftwares\AdminBundle\Field\Fields;
use AjroudSoftwares\AdminBundle\Resource\Admin;
use App\Accounting\MainCurrency;
use App\Entity\Product;

/** Products and services sold (the price list, in the main currency), with stock levels when tracked (set from stock movements). */
#[AsAdmin(Product::class, label: 'admin.resource.product', singular: 'admin.resource.product_one', icon: 'bi:box-seam', group: 'admin.group.stock', order: 46)]
final class ProductAdmin extends Admin
{
    public function __construct(private readonly MainCurrency $currency)
    {
    }

    public function fields(Fields $fields): void
    {
        $fields->text('name')->filterable();
        $fields->text('sku')->filterable();
        $fields->choice('type', array_combine(Product::TYPES, array_map(static fn (string $v): string => 'admin.product.type_' . $v, Product::TYPES)))->filterable();
        $fields->money('unitPrice', $this->currency->get());
        $fields->money('purchasePrice', $this->currency->get())->hideOnIndex();
        $fields->percent('tva')->hideOnIndex();
        $fields->text('unit')->hideOnIndex();
        $fields->boolean('stockTracked')->hideOnIndex();
        $fields->number('stock')->hideOnForm();
        $fields->number('stockAlert')->hideOnIndex();
        $fields->boolean('active')->filterable()->editableInList();
        $fields->textarea('description')->hideOnIndex();
    }

    public function configure(AdminConfig $config): void
    {
        $config->importable();
        $config->defaultSort('name', 'ASC');
    }
}
