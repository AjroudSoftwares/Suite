<?php

declare(strict_types=1);

namespace App\Backoffice;

use AjroudSoftwares\AdminBundle\Attribute\AsAdmin;
use AjroudSoftwares\AdminBundle\Field\Fields;
use AjroudSoftwares\AdminBundle\Resource\Admin;
use App\Entity\DeliveryNoteLine;

/** Lines of delivery notes, edited from the note's page (children field "lines"), so no menu entry. */
#[AsAdmin(DeliveryNoteLine::class, label: 'admin.resource.delivery_note_line', singular: 'admin.resource.delivery_note_line_one', icon: 'bi:list-ol', group: 'admin.group.billing', menu: false)]
final class DeliveryNoteLineAdmin extends Admin
{
    public function fields(Fields $fields): void
    {
        $fields->relation('deliveryNote')->filterable();
        $fields->relation('product')->help('admin.delivery_note_line.product_help');
        $fields->textarea('description')->showOnIndex();
        $fields->number('quantity');
        $fields->text('unit');
        $fields->integer('position')->hideOnIndex();
    }
}
