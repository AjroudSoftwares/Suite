<?php

declare(strict_types=1);

namespace App\Backoffice;

use AjroudSoftwares\AdminBundle\Attribute\AsAdmin;
use AjroudSoftwares\AdminBundle\Field\Fields;
use AjroudSoftwares\AdminBundle\Resource\Admin;
use App\Entity\Service;

/** Services of the public site. Title and description are translated (language tabs). */
#[AsAdmin(Service::class, label: 'admin.resource.service', singular: 'admin.resource.service_one', icon: 'bi:briefcase', group: 'admin.group.content', order: 1)]
final class ServiceAdmin extends Admin
{
    public function fields(Fields $fields): void
    {
        $fields->id();
        $fields->text('title')->filterable();
        $fields->richText('description');
        $fields->list('images')->help('admin.service.images_help');
        $fields->boolean('disabled')->filterable()->editableInList();
    }
}
