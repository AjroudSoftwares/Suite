<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Datagrid;

use AjroudSoftwares\AdminBundle\Field\Field;
use AjroudSoftwares\AdminBundle\Field\FieldType;
use AjroudSoftwares\AdminBundle\Translation\TranslatableAdapter;
use Doctrine\ORM\QueryBuilder;

/**
 * Turns one filter value from the request into a query condition, by field type (FieldType::filterDescription()).
 * Invalid or empty values are ignored rather than rejected: a filter never breaks the list.
 *
 * @internal
 */
final readonly class FilterApplier
{
    public function __construct(private TranslatableAdapter $translations)
    {
    }

    /**
     * @param class-string $class the listed records' class
     *
     * @return mixed the normalized value when the filter applies, null when it is ignored
     */
    public function apply(QueryBuilder $query, string $alias, string $class, Field $field, mixed $value): mixed
    {
        $column = $alias . '.' . $field->name;
        $param = 'filter_' . str_replace('.', '_', $field->name);

        switch ($field->type) {
            case FieldType::Text:
            case FieldType::Textarea:
            case FieldType::RichText:
            case FieldType::Blocks:
            case FieldType::Email:
            case FieldType::Url:
            case FieldType::List:
                if (!\is_string($value) || !TextSearch::bind($query, $param, $value)) {
                    return null;
                }
                $translated = $this->translations->searchCondition($query, $alias, $class, $field->name, $param);
                $query->andWhere(TextSearch::contains($query, $column, $param) . ($translated !== null ? ' OR ' . $translated : ''));

                return trim($value);
            case FieldType::Children:
                return null;
            case FieldType::Image:
                if ($value !== '1' && $value !== '0') {
                    return null;
                }
                $query->andWhere($value === '1' ? \sprintf("%1\$s IS NOT NULL AND %1\$s <> ''", $column) : \sprintf("(%1\$s IS NULL OR %1\$s = '')", $column));

                return $value;
            case FieldType::Boolean:
                if ($value !== '1' && $value !== '0') {
                    return null;
                }
                $query->andWhere(\sprintf('%s = :%s', $column, $param))->setParameter($param, $value === '1');

                return $value;
            case FieldType::Id:
            case FieldType::Integer:
            case FieldType::Number:
            case FieldType::Money:
            case FieldType::Percent:
            case FieldType::Choice:
                if (!\is_string($value) || $value === '') {
                    return null;
                }
                $choices = $field->getChoices();
                $typed = \is_string($choices) && is_subclass_of($choices, \BackedEnum::class) ? $choices::tryFrom($value) : $value;
                if ($typed === null || (\is_string($typed) && !ColumnValue::fits($typed, $query->getEntityManager()->getClassMetadata($class)->getTypeOfField($field->name)))) {
                    return null;
                }
                $query->andWhere(\sprintf('%s = :%s', $column, $param))->setParameter($param, $typed);

                return $value;
            case FieldType::Relation:
                if (!\is_string($value) || $value === '' || !ColumnValue::fits($value, self::identifierType($query, $field))) {
                    return null;
                }
                $query->andWhere(\sprintf($field->isMultiple() ? ':%2$s MEMBER OF %1$s' : 'IDENTITY(%1$s) = :%2$s', $column, $param))->setParameter($param, $value);

                return $value;
            case FieldType::Date:
            case FieldType::DateTime:
                $range = \is_array($value) ? $value : [];
                $applied = [];
                foreach (['from' => '>=', 'to' => '<='] as $bound => $operator) {
                    $date = \is_string($range[$bound] ?? null) ? \DateTimeImmutable::createFromFormat('!Y-m-d', $range[$bound]) : false;
                    if ($date === false) {
                        continue;
                    }
                    $date = $bound === 'to' ? $date->setTime(23, 59, 59) : $date;
                    $query->andWhere(\sprintf('%s %s :%s_%s', $column, $operator, $param, $bound))->setParameter($param . '_' . $bound, $date);
                    $applied[$bound] = $date->format('Y-m-d');
                }

                return $applied !== [] ? $applied : null;
        }
    }

    private static function identifierType(QueryBuilder $query, Field $field): ?string
    {
        $target = $field->getTargetEntity();
        $metadata = $target !== null ? $query->getEntityManager()->getClassMetadata($target) : null;

        return $metadata?->getTypeOfField($metadata->getIdentifierFieldNames()[0] ?? '');
    }
}
