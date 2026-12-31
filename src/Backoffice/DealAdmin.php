<?php

declare(strict_types=1);

namespace App\Backoffice;

use AjroudSoftwares\AdminBundle\Attribute\AsAdmin;
use AjroudSoftwares\AdminBundle\Config\AdminConfig;
use AjroudSoftwares\AdminBundle\Field\Fields;
use AjroudSoftwares\AdminBundle\Resource\Admin;
use App\Entity\Deal;
use App\Service\Crm\DealStages;

/** Deals: the sales pipeline, from lead to won or lost, with amounts and expected closing dates. */
#[AsAdmin(Deal::class, label: 'admin.resource.deal', singular: 'admin.resource.deal_one', icon: 'bi:funnel', group: 'admin.group.sales', order: 34)]
final class DealAdmin extends Admin
{
    use HasCurrencyField;

    public function __construct(private readonly DealStages $stages)
    {
    }

    public function fields(Fields $fields): void
    {
        $fields->text('title')->filterable();
        $fields->relation('prospect')->filterable();
        $fields->choice('stage', $this->stages->labels())->filterable()->editableInList();
        $fields->choice('lostReason', array_combine(Deal::LOST_REASONS, array_map(static fn (string $v): string => 'admin.deal.lost_' . $v, Deal::LOST_REASONS)))->hideOnIndex()->filterable()->help('admin.deal.lost_help');
        $fields->money('amount', currencyField: 'currency');
        $this->currencyField($fields, 'currency')->hideOnIndex();
        $fields->integer('probability')->hideOnIndex();
        $fields->number('weightedAmount')->hideOnForm()->hideOnIndex();
        $fields->date('expectedClose')->filterable();
        $fields->relation('quote')->hideOnIndex();
        $fields->relation('owner')->filterable();
        $fields->dateTime('closedAt')->hideOnForm()->hideOnIndex();
        $fields->dateTime('stageChangedAt')->hideOnForm()->hideOnIndex();
        $fields->textarea('notes')->hideOnIndex();
    }

    public function configure(AdminConfig $config): void
    {
        $config->importable();
        $config->defaultSort('expectedClose', 'ASC');
    }
}
