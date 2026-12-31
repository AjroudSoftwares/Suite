<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Publishing;

use AjroudSoftwares\AdminBundle\Field\FieldType;
use AjroudSoftwares\AdminBundle\Form\FormValues;
use AjroudSoftwares\AdminBundle\Form\TranslationFields;
use AjroudSoftwares\AdminBundle\Form\UploadFields;
use AjroudSoftwares\AdminBundle\Resource\AdminResource;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\PropertyAccess\PropertyAccessorInterface;

/**
 * The values of a record as its edit form holds them, which the form can take back: one entry for each input
 * ("title", "title__ar"), the stored path of an image, and the states.
 *
 * @internal
 */
final readonly class Snapshots
{
    /** Not an input: the place of the record in each language. */
    public const string STATES = '@states';

    public function __construct(private RecordStates $states, private PropertyAccessorInterface $properties)
    {
    }

    /**
     * @param FormInterface<object> $form the record's edit form, not submitted
     *
     * @return array<string, mixed>
     */
    public function of(AdminResource $resource, object $record, FormInterface $form): array
    {
        $except = $resource->config->getRevisions()->except ?? [];
        $values = [];
        foreach ($form as $input => $child) {
            $name = explode(TranslationFields::SEPARATOR, (string) $input)[0];
            $field = $resource->field($name);
            if (\in_array($name, $except, true) || UploadFields::fieldOf((string) $input) !== (string) $input || FormValues::isSecret($child)) {
                continue;
            }
            $values[(string) $input] = $field?->type === FieldType::Image
                ? $this->image($record, $name)
                : FormValues::of($child);
        }
        if ($resource->config->getPublishing() !== null) {
            $values[self::STATES] = $this->states->places($resource, $record);
        }

        return $values;
    }

    /** The stored file of an image field, as a version keeps it. */
    public function image(object $record, string $name): mixed
    {
        return FormValues::plain($this->properties->isReadable($record, $name) ? $this->properties->getValue($record, $name) : null);
    }

    /**
     * @param array<string, mixed> $before
     * @param array<string, mixed> $after
     *
     * @return list<string> what both have and differs, so that a field added to the admin later is not a change
     */
    public static function difference(array $before, array $after): array
    {
        return array_keys(array_filter($after, static fn (mixed $value, string $name): bool => \array_key_exists($name, $before) && self::sorted($before[$name]) !== self::sorted($value), \ARRAY_FILTER_USE_BOTH));
    }

    /** MySQL stores the keys of a JSON object in an order of its own: that is no difference. */
    private static function sorted(mixed $value): mixed
    {
        if (!\is_array($value)) {
            return $value;
        }
        if (!array_is_list($value)) {
            ksort($value);
        }

        return array_map(self::sorted(...), $value);
    }

    /**
     * @param array<string, mixed> $snapshot
     *
     * @return list<string> stored files it needs
     */
    public static function files(AdminResource $resource, array $snapshot): array
    {
        $files = [];
        foreach ($resource->fields as $field) {
            $value = $field->type === FieldType::Image ? $snapshot[$field->name] ?? null : null;
            if (\is_string($value)) {
                $files[] = $value;
            }
        }

        return $files;
    }
}
