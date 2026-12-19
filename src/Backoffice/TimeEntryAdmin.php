<?php

declare(strict_types=1);

namespace App\Backoffice;

use AjroudSoftwares\AdminBundle\Attribute\AsAdmin;
use AjroudSoftwares\AdminBundle\Config\AdminConfig;
use AjroudSoftwares\AdminBundle\Field\Fields;
use AjroudSoftwares\AdminBundle\Resource\Admin;
use App\Entity\TimeEntry;

/** Time entries: hours spent per client and deal, billable or not, linked to the invoice once billed. */
#[AsAdmin(TimeEntry::class, label: 'admin.resource.time_entry', singular: 'admin.resource.time_entry_one', icon: 'bi:stopwatch', group: 'admin.group.sales', order: 36)]
final class TimeEntryAdmin extends Admin
{
    public function fields(Fields $fields): void
    {
        $fields->date('date')->filterable();
        $fields->number('hours');
        $fields->textarea('description')->showOnIndex();
        $fields->relation('prospect')->filterable();
        $fields->relation('deal')->hideOnIndex();
        $fields->relation('user')->filterable();
        $fields->boolean('billable')->filterable();
        $fields->number('rate')->hideOnIndex();
        $fields->number('amount')->hideOnForm();
        $fields->relation('invoice')->hideOnIndex();
    }

    public function configure(AdminConfig $config): void
    {
        $config->importable();
        $config->defaultSort('date', 'DESC');
    }
}
