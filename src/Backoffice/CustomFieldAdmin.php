<?php

declare(strict_types=1);

namespace App\Backoffice;

use AjroudSoftwares\AdminBundle\Attribute\AsAdmin;
use AjroudSoftwares\AdminBundle\Config\AdminConfig;
use AjroudSoftwares\AdminBundle\Field\Fields;
use AjroudSoftwares\AdminBundle\Resource\Admin;
use App\Entity\CustomField;

/**
 * Paramètres → Custom fields: extra fields on clients and prospects, products, deals and suppliers
 * (Backoffice\CustomFields). Name and type are set once; deleting a field deletes its values (CustomFieldListener).
 */
#[AsAdmin(CustomField::class, label: 'admin.resource.custom_field', singular: 'admin.resource.custom_field_one', icon: 'bi:input-cursor-text', group: 'admin.group.settings', order: 46)]
final class CustomFieldAdmin extends Admin
{
    public function fields(Fields $fields): void
    {
        $fields->choice('resource', array_combine(array_keys(CustomField::RESOURCES), array_map(static fn (string $name): string => 'admin.custom_field.resources.' . $name, array_keys(CustomField::RESOURCES))))
            ->required()->filterable()->hideOnEdit();
        $fields->text('label')->required();
        $fields->text('name')->required()->help('admin.custom_field.name_help')->hideOnEdit();
        $fields->choice('type', array_combine(CustomField::TYPES, array_map(static fn (string $type): string => 'admin.custom_field.types.' . $type, CustomField::TYPES)))
            ->required()->hideOnEdit();
        $fields->textarea('choices')->help('admin.custom_field.choices_help');
        $fields->boolean('inList')->help('admin.custom_field.in_list_help');
        $fields->integer('position')->hideOnIndex();
    }

    public function configure(AdminConfig $config): void
    {
        $config->defaultSort('resource', 'ASC');
    }
}
