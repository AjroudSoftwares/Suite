<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Publishing;

use AjroudSoftwares\AdminBundle\Datagrid\ListQuery;
use AjroudSoftwares\AdminBundle\Field\FieldType;
use AjroudSoftwares\AdminBundle\Form\UploadFields;
use AjroudSoftwares\AdminBundle\Resource\AdminResource;
use Symfony\Component\Form\FormInterface;

/**
 * Tells which inputs of an admin form a submission really changed: the values are noted when the form is built, before
 * the submission writes into the record.
 *
 * @internal
 */
final class RecordChanges
{
    /** @var \WeakMap<object, array<string, mixed>> values by input */
    private \WeakMap $before;

    /** @var \WeakMap<object, array<string, mixed>> versions for the history (Snapshots) */
    private \WeakMap $snapshots;

    public function __construct(
        private readonly RecordStates $states,
        private readonly Workflows $workflows,
        private readonly ListQuery $lists,
        private readonly Snapshots $versions,
    ) {
        $this->before = new \WeakMap();
        $this->snapshots = new \WeakMap();
    }

    /**
     * Called when the form of a record is built. A new record starts at the first place of its workflow.
     *
     * @param FormInterface<object> $form
     * @param bool                  $partial the form has one field only (quick edit in the list)
     */
    public function start(AdminResource $resource, object $record, FormInterface $form, bool $creating, bool $partial): void
    {
        if (!$creating && !$partial && $resource->config->getRevisions() !== null) {
            $this->snapshots[$record] = $this->versions->of($resource, $record, $form);
        }
        $rules = $resource->config->getPublishing();
        if ($rules === null) {
            return;
        }
        if ($creating) {
            $this->states->set($resource, $record, $this->states->locales($rules)[0], $this->workflows->initial($rules));

            return;
        }
        $this->before[$record] = $this->values($resource, $form);
    }

    /** @return array<string, mixed>|null the record when its form was last built */
    public function snapshot(object $record): ?array
    {
        return $this->snapshots[$record] ?? null;
    }

    /**
     * @param FormInterface<object> $form submitted
     *
     * @return list<string> names of the inputs: "title", "title__ar", "cover"
     */
    public function of(AdminResource $resource, object $record, FormInterface $form): array
    {
        $before = $this->before[$record] ?? [];
        $changed = [];
        foreach ($this->values($resource, $form) as $input => $value) {
            if (!\array_key_exists($input, $before) || $before[$input] !== $value) {
                $changed[] = $input;
            }
        }

        // An older version brings its images back without the form (RevisionRestorer).
        $version = $this->snapshot($record) ?? [];
        foreach ($resource->formFields() as $field) {
            if ($field->type === FieldType::Image && \array_key_exists($field->name, $version) && $version[$field->name] !== $this->versions->image($record, $field->name)) {
                $changed[] = $field->name;
            }
        }

        return array_values(array_unique([...$changed, ...$this->images($resource, $form)]));
    }

    /**
     * @param FormInterface<object> $form
     *
     * @return list<string> image fields that get a new file or lose theirs
     */
    public function images(AdminResource $resource, FormInterface $form): array
    {
        $changed = [];
        foreach ($resource->formFields() as $field) {
            if ($field->type === FieldType::Image && UploadFields::changes($form, $field->name)) {
                $changed[] = $field->name;
            }
        }

        return $changed;
    }

    /**
     * @param FormInterface<object> $form
     *
     * @return array<string, mixed>
     */
    private function values(AdminResource $resource, FormInterface $form): array
    {
        $values = [];
        foreach ($form as $input => $child) {
            if ($resource->field(UploadFields::fieldOf((string) $input))?->type !== FieldType::Image) {
                $values[(string) $input] = $this->comparable($child->getData());
            }
        }

        return $values;
    }

    private function comparable(mixed $value): mixed
    {
        return match (true) {
            $value === null, $value === '' => null,
            \is_string($value) => str_replace("\r\n", "\n", $value), // what a browser sends for a line break
            \is_int($value), \is_float($value) => (float) $value,
            $value instanceof \DateTimeInterface => $value->format('Y-m-d H:i:s'),
            $value instanceof \UnitEnum => $value->name,
            is_iterable($value) => array_map($this->comparable(...), array_values([...$value])),
            \is_object($value) => $this->lists->identifierOf($value) ?: spl_object_id($value),
            default => $value,
        };
    }
}
