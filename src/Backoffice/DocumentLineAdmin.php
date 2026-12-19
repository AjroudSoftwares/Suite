<?php

declare(strict_types=1);

namespace App\Backoffice;

use AjroudSoftwares\AdminBundle\Attribute\AsAdmin;
use AjroudSoftwares\AdminBundle\Field\Fields;
use AjroudSoftwares\AdminBundle\Resource\Admin;
use App\Entity\DocumentLine;

/**
 * Lines of quotes and invoices, edited from the document's detail page (children field "lines"), so no menu entry.
 * Saving one updates the document's amount (DocumentTotalsListener).
 */
#[AsAdmin(DocumentLine::class, label: 'admin.resource.document_line', singular: 'admin.resource.document_line_one', icon: 'bi:list-ol', group: 'admin.group.billing', menu: false)]
final class DocumentLineAdmin extends Admin
{
    public function fields(Fields $fields): void
    {
        $fields->relation('document')->filterable();
        $fields->relation('product')->hideOnIndex();
        $fields->integer('position')->hideOnIndex();
        $fields->textarea('description')->showOnIndex();
        $fields->number('quantity');
        $fields->text('unit');
        $fields->number('unitPrice');
        $fields->number('total')->hideOnForm();
    }
}
