<?php

declare(strict_types=1);

namespace App\Backoffice;

use AjroudSoftwares\AdminBundle\Attribute\AsAdmin;
use AjroudSoftwares\AdminBundle\Config\AdminConfig;
use AjroudSoftwares\AdminBundle\Field\Fields;
use AjroudSoftwares\AdminBundle\Resource\Admin;
use App\Entity\Client;

/**
 * Clients: quotes and invoices on their page. The portal module (Enterprise) adds "Invite" (ClientPortalExtension);
 * its confirmation asks for the email language (templates/backoffice/client/crud/action.html.twig).
 */
#[AsAdmin(Client::class, label: 'admin.resource.client', singular: 'admin.resource.client_one', icon: 'bi:person-check', group: 'admin.group.sales', order: 33)]
final class ClientAdmin extends Admin
{
    public function __construct(private readonly EmailLocale $languages)
    {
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
    }

    public function configure(AdminConfig $config): void
    {
        $config->importable();
    }
}
