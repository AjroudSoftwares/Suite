<?php

declare(strict_types=1);

namespace App\Backoffice;

use AjroudSoftwares\AdminBundle\Action\ActionResult;
use AjroudSoftwares\AdminBundle\Attribute\AsAction;
use AjroudSoftwares\AdminBundle\Attribute\AsAdmin;
use AjroudSoftwares\AdminBundle\Config\AdminConfig;
use AjroudSoftwares\AdminBundle\Field\Fields;
use AjroudSoftwares\AdminBundle\Resource\Admin;
use App\Entity\Invoice;

/** Invoices: numbered on creation (FAC-0001…), sent by email, marked paid; overdue once past the due date. */
#[AsAdmin(Invoice::class, label: 'admin.resource.invoice', singular: 'admin.resource.invoice_one', icon: 'bi:receipt', group: 'admin.group.billing', order: 41)]
final class InvoiceAdmin extends Admin
{
    public function __construct(private readonly BillingActions $billing)
    {
    }

    public function fields(Fields $fields): void
    {
        $fields->integer('number')->hideOnForm();
        $fields->relation('prospect')->filterable();
        $fields->relation('services');
        $fields->money('amount', currencyField: 'devise')->help('admin.invoice.amount_help');
        $fields->percent('tva');
        $fields->text('devise');
        $fields->children('lines');
        $fields->date('startDate');
        $fields->date('endDate');
        $fields->date('dueDate')->filterable();
        $fields->boolean('Paid')->filterable()->editableInList()->help('admin.invoice.paid_help');
        $fields->money('balance', currencyField: 'devise')->hideOnForm()->hideOnIndex();
        $fields->children('payments');
        $fields->children('creditNotes');
        $fields->choice('status', BillingActions::STATUSES)->hideOnForm();
        $fields->dateTime('sentAt')->hideOnForm();
    }

    public function configure(AdminConfig $config): void
    {
        $config->defaultSort('number', 'DESC')->importable();
    }

    #[AsAction(label: 'admin.action.print', icon: 'bi:printer')]
    public function print(Invoice $invoice): ActionResult
    {
        return $this->billing->print($invoice);
    }

    #[AsAction(label: 'admin.action.send', icon: 'bi:send', confirm: true, style: 'primary')]
    public function send(Invoice $invoice): ActionResult
    {
        return $this->billing->send($invoice);
    }
}
