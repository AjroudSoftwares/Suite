<?php

declare(strict_types=1);

namespace App\Backoffice;

use AjroudSoftwares\AdminBundle\Attribute\AsAdmin;
use AjroudSoftwares\AdminBundle\Field\Fields;
use AjroudSoftwares\AdminBundle\Resource\Admin;
use App\Entity\Button;

/** Buttons of the announcements. The label is translated (language tabs). */
#[AsAdmin(Button::class, label: 'admin.resource.button', singular: 'admin.resource.button_one', icon: 'bi:hand-index', group: 'admin.group.content', order: 11)]
final class ButtonAdmin extends Admin
{
    public function fields(Fields $fields): void
    {
        $fields->text('label');
        $fields->url('url');
        $fields->choice('type', Colors::choices(buttonsOnly: true));
        $fields->relation('stickyFlash')->filterable();
    }
}
