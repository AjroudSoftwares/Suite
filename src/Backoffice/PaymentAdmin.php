<?php

declare(strict_types=1);

namespace App\Backoffice;

use AjroudSoftwares\AdminBundle\Attribute\AsAdmin;
use AjroudSoftwares\AdminBundle\Config\AdminConfig;
use AjroudSoftwares\AdminBundle\Field\Fields;
use AjroudSoftwares\AdminBundle\Resource\Admin;
use App\Entity\Payment;

/** Payments received for invoices, in full or in part; an invoice is marked paid once they cover it. */
#[AsAdmin(Payment::class, label: 'admin.resource.payment', singular: 'admin.resource.payment_one', icon: 'bi:cash-coin', group: 'admin.group.billing', order: 43)]
final class PaymentAdmin extends Admin
{
    public function fields(Fields $fields): void
    {
        $fields->date('date')->filterable();
        $fields->relation('invoice')->filterable();
        $fields->number('amount');
        $fields->choice('method', array_combine(Payment::METHODS, array_map(static fn (string $v): string => 'admin.payment.method_' . $v, Payment::METHODS)))->filterable();
        $fields->text('reference');
        $fields->textarea('notes')->hideOnIndex();
    }

    public function configure(AdminConfig $config): void
    {
        $config->importable();
        $config->defaultSort('date', 'DESC');
    }
}
