<?php

declare(strict_types=1);

namespace App\Backoffice\CustomFields;

use AjroudSoftwares\AdminBundle\Field\Fields;
use AjroudSoftwares\AdminBundle\Field\FieldType;
use AjroudSoftwares\AdminBundle\Resource\AdminExtension;
use App\Service\CustomFields;

/**
 * Adds the custom fields defined in Paramètres → Custom fields to an admin: forms, detail page, list (when asked),
 * CSV import and export. Each value is read and written at customFields[name] (HasCustomFields), through
 * Field::path(), so it is not sortable nor searchable.
 */
abstract class CustomFieldsExtension extends AdminExtension
{
    public function __construct(private readonly CustomFields $customFields)
    {
    }

    /** The record the extended admin edits, by data API name (CustomField::RESOURCES). */
    abstract protected function resource(): string;

    public function fields(Fields $fields): void
    {
        foreach ($this->customFields->of($this->resource()) as $custom) {
            $name = 'custom_' . $custom->getName();
            $field = match ($custom->getType()) {
                'number' => $fields->add($name, FieldType::Number),
                'date' => $fields->add($name, FieldType::Date),
                'boolean' => $fields->add($name, FieldType::Boolean),
                'choice' => $fields->add($name, FieldType::Choice)->choices(array_combine($custom->getChoiceList(), $custom->getChoiceList())),
                default => $fields->add($name, FieldType::Text),
            };
            $field->path('customFields[' . $custom->getName() . ']')->label($custom->getLabel());
            $custom->isInList() ? $field->showOnIndex() : $field->hideOnIndex();
        }
    }
}
