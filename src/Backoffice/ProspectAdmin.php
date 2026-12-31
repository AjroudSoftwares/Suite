<?php

declare(strict_types=1);

namespace App\Backoffice;

use AjroudSoftwares\AdminBundle\Action\ActionResult;
use AjroudSoftwares\AdminBundle\Attribute\AsAction;
use AjroudSoftwares\AdminBundle\Attribute\AsAdmin;
use AjroudSoftwares\AdminBundle\Config\AdminConfig;
use AjroudSoftwares\AdminBundle\Field\Fields;
use AjroudSoftwares\AdminBundle\Resource\Admin;
use App\Entity\Prospect;
use App\Service\Crm\LeadConverter;

/** Prospects: their quotes and meetings are listed on their page. */
#[AsAdmin(Prospect::class, label: 'admin.resource.prospect', singular: 'admin.resource.prospect_one', icon: 'bi:person-badge', group: 'admin.group.sales', order: 32)]
final class ProspectAdmin extends Admin
{
    public function __construct(
        private readonly LeadConverter $converter,
        private readonly SalesActions $actions,
        private readonly EmailLocale $languages,
    ) {
    }

    public function fields(Fields $fields): void
    {
        $fields->id();
        $fields->text('username')->filterable();
        $fields->email('email')->filterable();
        $fields->textarea('description');
        $fields->textarea('address');
        $fields->text('phone')->searchable();
        $fields->url('website')->hideOnIndex();
        $fields->text('source')->hideOnIndex()->filterable()->help('admin.client.source_help');
        $fields->relation('owner')->hideOnIndex()->filterable();
        $fields->text('taxId')->hideOnIndex();
        $fields->choice('language', $this->languages->choices())->hideOnIndex()->help('admin.client.language_help');
        $fields->children('people');
        $fields->children('quotes');
        $fields->children('meetings');
    }

    public function configure(AdminConfig $config): void
    {
        $config->importable();
    }

    #[AsAction(label: 'admin.action.to_client', icon: 'bi:person-check', confirm: true, style: 'primary')]
    public function toClient(Prospect $prospect): ActionResult
    {
        $client = $this->converter->toClient($prospect);

        return $this->actions->openConverted($client, (string) $client->getId());
    }
}
