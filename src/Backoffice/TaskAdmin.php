<?php

declare(strict_types=1);

namespace App\Backoffice;

use AjroudSoftwares\AdminBundle\Attribute\AsAdmin;
use AjroudSoftwares\AdminBundle\Config\AdminConfig;
use AjroudSoftwares\AdminBundle\Field\Fields;
use AjroudSoftwares\AdminBundle\Resource\Admin;
use App\Entity\Task;

/** Tasks: calls, emails, meetings and to-dos to follow up prospects and deals. */
#[AsAdmin(Task::class, label: 'admin.resource.task', singular: 'admin.resource.task_one', icon: 'bi:check2-square', group: 'admin.group.sales', order: 35)]
final class TaskAdmin extends Admin
{
    public function fields(Fields $fields): void
    {
        $fields->text('title')->filterable();
        $fields->choice('type', array_combine(Task::TYPES, array_map(static fn (string $v): string => 'admin.task.type_' . $v, Task::TYPES)))->filterable();
        $fields->dateTime('dueAt')->filterable();
        $fields->boolean('done')->filterable()->editableInList();
        $fields->relation('prospect')->filterable();
        $fields->relation('deal')->hideOnIndex();
        $fields->relation('assignee')->filterable();
        $fields->textarea('notes')->hideOnIndex();
    }

    public function configure(AdminConfig $config): void
    {
        $config->importable();
        $config->defaultSort('dueAt', 'ASC');
    }
}
