<?php

declare(strict_types=1);

namespace App\Backoffice;

use AjroudSoftwares\AdminBundle\Attribute\AsAdmin;
use AjroudSoftwares\AdminBundle\Field\Fields;
use AjroudSoftwares\AdminBundle\Resource\Admin;
use App\Entity\Project;

/** Portfolio projects of the public site. Title and description are translated; images go to assets/media/projects. */
#[AsAdmin(Project::class, label: 'admin.resource.project', singular: 'admin.resource.project_one', icon: 'bi:kanban', group: 'admin.group.content', order: 3)]
final class ProjectAdmin extends Admin
{
    public function fields(Fields $fields): void
    {
        $fields->id();
        $fields->image('image', folder: 'projects');
        $fields->text('title')->filterable();
        $fields->richText('description');
        $fields->url('link');
        $fields->boolean('disabled')->filterable()->editableInList();
    }
}
