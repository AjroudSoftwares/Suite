<?php

declare(strict_types=1);

namespace App\Backoffice;

use AjroudSoftwares\AdminBundle\Action\ActionResult;
use AjroudSoftwares\AdminBundle\Attribute\AsAction;
use AjroudSoftwares\AdminBundle\Attribute\AsAdmin;
use AjroudSoftwares\AdminBundle\Config\AdminConfig;
use AjroudSoftwares\AdminBundle\Field\Fields;
use AjroudSoftwares\AdminBundle\Resource\Admin;
use App\Entity\CreditNote;

/** Credit notes: cancel all or part of an invoice (AV-0001…), with lines; their total settles the invoice. */
#[AsAdmin(CreditNote::class, label: 'admin.resource.credit_note', singular: 'admin.resource.credit_note_one', icon: 'bi:receipt-cutoff', group: 'admin.group.billing', order: 42)]
final class CreditNoteAdmin extends Admin
{
    use HasCurrencyField;

    public function __construct(private readonly BillingActions $billing)
    {
    }

    public function fields(Fields $fields): void
    {
        $fields->integer('number')->hideOnForm();
        $fields->relation('invoice')->filterable();
        $fields->relation('prospect')->filterable();
        $fields->money('amount', currencyField: 'devise')->help('admin.credit_note.amount_help');
        $fields->percent('tva');
        $this->currencyField($fields, 'devise');
        $fields->textarea('reason')->hideOnIndex();
        $fields->children('lines');
        $fields->dateTime('createdAt')->hideOnForm()->hideOnIndex();
    }

    public function configure(AdminConfig $config): void
    {
        $config->defaultSort('number', 'DESC')->importable();
    }

    #[AsAction(label: 'admin.action.print', icon: 'bi:printer', readOnly: true)]
    public function print(CreditNote $creditNote): ActionResult
    {
        return $this->billing->print($creditNote);
    }
}
