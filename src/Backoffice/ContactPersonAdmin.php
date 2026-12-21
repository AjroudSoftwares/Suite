<?php

declare(strict_types=1);

namespace App\Backoffice;

use AjroudSoftwares\AdminBundle\Attribute\AsAdmin;
use AjroudSoftwares\AdminBundle\Field\Fields;
use AjroudSoftwares\AdminBundle\Resource\Admin;
use App\Entity\ContactPerson;

/** People at a client or prospect, edited from its page (children field "people"), so no menu entry. */
#[AsAdmin(ContactPerson::class, label: 'admin.resource.contact_person', singular: 'admin.resource.contact_person_one', icon: 'bi:person-lines-fill', group: 'admin.group.sales', menu: false)]
final class ContactPersonAdmin extends Admin
{
    public function fields(Fields $fields): void
    {
        $fields->relation('prospect')->filterable();
        $fields->text('name');
        $fields->text('role');
        $fields->email('email');
        $fields->text('phone');
        $fields->boolean('main')->help('admin.contact_person.main_help');
    }
}
