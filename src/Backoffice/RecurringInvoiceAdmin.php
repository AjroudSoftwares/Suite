<?php

declare(strict_types=1);

namespace App\Backoffice;

use AjroudSoftwares\AdminBundle\Action\ActionResult;
use AjroudSoftwares\AdminBundle\Attribute\AsAction;
use AjroudSoftwares\AdminBundle\Attribute\AsAdmin;
use AjroudSoftwares\AdminBundle\Config\AdminConfig;
use AjroudSoftwares\AdminBundle\Field\Fields;
use AjroudSoftwares\AdminBundle\Resource\Admin;
use App\Entity\RecurringInvoice;
use App\Service\Billing\RecurringInvoices;

/** Recurring invoices: a template invoice copied every month, quarter or year by the hourly tick (RecurringInvoices). */
#[AsAdmin(RecurringInvoice::class, label: 'admin.resource.recurring_invoice', singular: 'admin.resource.recurring_invoice_one', icon: 'bi:arrow-repeat', group: 'admin.group.billing', order: 42)]
final class RecurringInvoiceAdmin extends Admin
{
    public function __construct(private readonly RecurringInvoices $recurring, private readonly SalesActions $actions)
    {
    }

    public function fields(Fields $fields): void
    {
        $fields->relation('template')->filterable()->help('admin.recurring_invoice.template_help');
        $fields->choice('frequency', array_combine(array_keys(RecurringInvoice::FREQUENCIES), array_map(static fn (string $f): string => 'admin.recurring_invoice.frequency_' . $f, array_keys(RecurringInvoice::FREQUENCIES))))->filterable();
        $fields->date('nextDate')->help('admin.recurring_invoice.next_date_help');
        $fields->boolean('active')->filterable()->editableInList();
        $fields->relation('lastInvoice')->hideOnForm();
        $fields->integer('created')->hideOnForm();
    }

    public function configure(AdminConfig $config): void
    {
        $config->defaultSort('nextDate', 'ASC');
    }

    #[AsAction(label: 'admin.action.invoice_now', icon: 'bi:receipt', confirm: true)]
    public function invoiceNow(RecurringInvoice $recurrence): ActionResult
    {
        $invoice = $this->recurring->create($recurrence);

        return $this->actions->openConverted($invoice, $invoice->idBase32());
    }
}
