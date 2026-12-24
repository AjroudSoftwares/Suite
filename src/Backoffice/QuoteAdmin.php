<?php

declare(strict_types=1);

namespace App\Backoffice;

use AjroudSoftwares\AdminBundle\Action\ActionResult;
use AjroudSoftwares\AdminBundle\Attribute\AsAction;
use AjroudSoftwares\AdminBundle\Attribute\AsAdmin;
use AjroudSoftwares\AdminBundle\Config\AdminConfig;
use AjroudSoftwares\AdminBundle\Field\Fields;
use AjroudSoftwares\AdminBundle\Resource\Admin;
use App\Entity\Quote;
use App\Service\Crm\LeadConverter;

/** Quotes: numbered on creation (DEV-0001…), sent by email with a signed link, converted into invoices. */
#[AsAdmin(Quote::class, label: 'admin.resource.quote', singular: 'admin.resource.quote_one', icon: 'bi:file-earmark-text', group: 'admin.group.billing', order: 40)]
final class QuoteAdmin extends Admin
{
    use HasCurrencyField;

    public function __construct(
        private readonly BillingActions $billing,
        private readonly LeadConverter $converter,
        private readonly SalesActions $actions,
    ) {
    }

    public function fields(Fields $fields): void
    {
        $fields->integer('number')->hideOnForm();
        $fields->relation('prospect')->filterable();
        $fields->relation('services');
        $fields->money('amount', currencyField: 'devise')->help('admin.quote.amount_help');
        $fields->percent('tva');
        $this->currencyField($fields, 'devise');
        $fields->children('lines');
        $fields->date('validUntil')->help('admin.quote.valid_until_help');
        $fields->choice('status', BillingActions::STATUSES)->hideOnForm();
        $fields->dateTime('sentAt')->hideOnForm();
        $fields->dateTime('acceptedAt')->hideOnForm();
        $fields->dateTime('createdAt')->hideOnForm()->hideOnIndex();
    }

    public function configure(AdminConfig $config): void
    {
        $config->defaultSort('number', 'DESC')->importable();
    }

    #[AsAction(label: 'admin.action.print', icon: 'bi:printer', readOnly: true)]
    public function print(Quote $quote): ActionResult
    {
        return $this->billing->print($quote);
    }

    #[AsAction(label: 'admin.action.send', icon: 'bi:send', confirm: true, style: 'primary')]
    public function send(Quote $quote): ActionResult
    {
        return $this->billing->send($quote);
    }

    #[AsAction(label: 'admin.action.to_invoice', icon: 'bi:receipt', confirm: true, role: 'ADMIN_INVOICE_NEW')]
    public function toInvoice(Quote $quote): ActionResult
    {
        $invoice = $this->converter->toInvoice($quote);

        return $this->actions->openConverted($invoice, $invoice->idBase32());
    }

    #[AsAction(label: 'admin.delivery_note.make', icon: 'bi:truck', role: 'ADMIN_DELIVERY_NOTE_NEW')]
    public function deliveryNote(Quote $document): ActionResult
    {
        return $this->billing->deliveryNote($document);
    }
}
