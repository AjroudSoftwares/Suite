<?php

declare(strict_types=1);

namespace App\Backoffice;

use AjroudSoftwares\AdminBundle\Attribute\AsAdmin;
use AjroudSoftwares\AdminBundle\Field\Fields;
use AjroudSoftwares\AdminBundle\Resource\Admin;
use App\Entity\PurchaseOrderLine;

/** Lines of purchase orders, edited from the order's page (children field "lines"), so no menu entry. */
#[AsAdmin(PurchaseOrderLine::class, label: 'admin.resource.purchase_order_line', singular: 'admin.resource.purchase_order_line_one', icon: 'bi:list-ol', group: 'admin.group.purchases', menu: false)]
final class PurchaseOrderLineAdmin extends Admin
{
    public function fields(Fields $fields): void
    {
        $fields->relation('purchaseOrder')->filterable();
        $fields->relation('product')->help('admin.purchase_order_line.product_help');
        $fields->textarea('description')->showOnIndex();
        $fields->number('quantity');
        $fields->number('received')->hideOnForm();
        $fields->text('unit');
        $fields->number('unitPrice');
        $fields->number('total')->hideOnForm();
    }
}
