<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Field;

use Doctrine\ORM\Mapping\ClassMetadata;

/**
 * Guesses a field's type and defaults from Doctrine metadata. Used for every field declared without a type and for
 * Fields::guess(). The rules are listed in docs/reference/field-types.md#guessing.
 *
 * @internal
 */
final class FieldGuesser
{
    private const array AUDIT_DATES = ['createdAt', 'updatedAt', 'deletedAt'];

    /**
     * Every field worth showing, in mapping order: identifier, columns, owning-side associations.
     *
     * @param ClassMetadata<object> $metadata
     *
     * @return list<Field>
     */
    public function all(ClassMetadata $metadata): array
    {
        $fields = [];
        foreach ([...$metadata->getFieldNames(), ...$metadata->getAssociationNames()] as $name) {
            if ($metadata->hasAssociation($name) && $metadata->isAssociationInverseSide($name)) {
                continue; // edited from the other side
            }
            $field = $this->guess($metadata, $name);
            if ($field !== null) {
                $fields[] = $field;
            }
        }

        return $fields;
    }

    /** @param ClassMetadata<object> $metadata */
    public function guess(ClassMetadata $metadata, string $name, ?FieldType $type = null): ?Field
    {
        if ($metadata->hasAssociation($name)) {
            $field = new Field($name, $type ?? FieldType::Relation);
            $field->withMetadata($metadata->getAssociationTargetClass($name), false);
            if ($metadata->isCollectionValuedAssociation($name)) {
                $field->multiple()->hideOnIndex();
            }

            return $field;
        }
        if (!$metadata->hasField($name)) {
            // Not mapped: a getter-only value (computed), display only.
            return (new Field($name, $type ?? FieldType::Text))->hideOnForm()->sortable(false)->searchable(false);
        }
        $doctrineType = (string) $metadata->getTypeOfField($name);
        $type ??= $this->typeOf($metadata, $name, $doctrineType);
        if ($type === null) {
            return null; // json, blobs…: declare them explicitly with a template
        }
        $field = new Field($name, $type);
        $field->withMetadata(null, str_ends_with($doctrineType, '_immutable'));
        $field->required(!$metadata->isNullable($name) && $type !== FieldType::Boolean);
        if (\in_array($name, $metadata->getIdentifierFieldNames(), true)) {
            $field->hideOnForm();
        }
        if (\in_array($name, self::AUDIT_DATES, true)) {
            $field->hideOnForm();
        }
        $enum = $metadata->getFieldMapping($name)->enumType;
        if ($enum !== null && is_subclass_of($enum, \BackedEnum::class)) {
            $field->choices($enum);
        }

        return $field;
    }

    /** @param ClassMetadata<object> $metadata */
    private function typeOf(ClassMetadata $metadata, string $name, string $doctrineType): ?FieldType
    {
        if (\in_array($name, $metadata->getIdentifierFieldNames(), true)) {
            return FieldType::Id;
        }
        if ($metadata->getFieldMapping($name)->enumType !== null) {
            return FieldType::Choice;
        }

        return match (true) {
            \in_array($doctrineType, ['string', 'ascii_string', 'guid'], true) => match (true) {
                (bool) preg_match('/e-?mail/i', $name) => FieldType::Email,
                (bool) preg_match('/(url|link|website)$/i', $name) => FieldType::Url,
                default => FieldType::Text,
            },
            $doctrineType === 'text' => FieldType::Textarea,
            \in_array($doctrineType, ['integer', 'smallint', 'bigint'], true) => FieldType::Integer,
            \in_array($doctrineType, ['decimal', 'float', 'smallfloat'], true) => FieldType::Number,
            $doctrineType === 'boolean' => FieldType::Boolean,
            \in_array($doctrineType, ['date', 'date_immutable'], true) => FieldType::Date,
            str_starts_with($doctrineType, 'datetime') => FieldType::DateTime,
            default => null,
        };
    }
}
