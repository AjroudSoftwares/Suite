<?php

declare(strict_types=1);

namespace App\Backoffice;

use AjroudSoftwares\AdminBundle\Attribute\AsAdmin;
use AjroudSoftwares\AdminBundle\Config\AdminConfig;
use AjroudSoftwares\AdminBundle\Field\Fields;
use AjroudSoftwares\AdminBundle\Resource\Admin;
use App\Entity\Expense;

/** Expenses: supplier invoices and receipts, with a photo of the original; typed in, or read from a scan by an AI agent. */
#[AsAdmin(Expense::class, label: 'admin.resource.expense', singular: 'admin.resource.expense_one', icon: 'bi:wallet2', group: 'admin.group.purchases', order: 45)]
final class ExpenseAdmin extends Admin
{
    use HasCurrencyField;

    public function fields(Fields $fields): void
    {
        $fields->date('date')->filterable();
        $fields->relation('supplier')->filterable();
        $fields->text('reference');
        $fields->choice('category', array_combine(Expense::CATEGORIES, array_map(static fn (string $c): string => 'admin.expense.category_' . $c, Expense::CATEGORIES)))->filterable();
        $fields->money('amount', currencyField: 'currency');
        $fields->percent('tva')->hideOnIndex();
        $fields->money('stampDuty', currencyField: 'currency')->hideOnIndex();
        $fields->money('total', currencyField: 'currency')->hideOnForm();
        $this->currencyField($fields, 'currency')->hideOnIndex();
        $fields->date('dueDate')->hideOnIndex();
        $fields->date('paidAt')->filterable();
        $fields->image('receipt', folder: 'expenses')->hideOnIndex();
        $fields->textarea('notes')->hideOnIndex();
    }

    public function configure(AdminConfig $config): void
    {
        $config->importable();
        $config->defaultSort('date', 'DESC');
    }
}
