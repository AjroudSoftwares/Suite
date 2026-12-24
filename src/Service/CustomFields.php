<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\CustomField;
use Doctrine\DBAL\Exception as DbalException;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Custom field definitions (Paramètres → Custom fields) by record, read once per request; and the check of a record's
 * values against them (CustomValuesValidator, the data API).
 */
final class CustomFields
{
    /** @var array<string, list<CustomField>> */
    private array $cache = [];

    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    /** @return list<CustomField> in their order; none before the migration has run */
    public function of(string $resource): array
    {
        if (!isset(CustomField::RESOURCES[$resource])) {
            return [];
        }
        try {
            return $this->cache[$resource] ??= $this->em->getRepository(CustomField::class)->findBy(['resource' => $resource], ['position' => 'ASC', 'id' => 'ASC']);
        } catch (DbalException) {
            return $this->cache[$resource] = [];
        }
    }

    /** The data API name of a record that can have custom fields (prospect for clients too), or null. */
    public static function resourceOf(object|string $record): ?string
    {
        foreach (CustomField::RESOURCES as $name => $class) {
            if (is_a($record, $class, true)) {
                return $name;
            }
        }

        return null;
    }

    /** Forgets the definitions read (after a change in Paramètres). */
    public function reset(): void
    {
        $this->cache = [];
    }

    /**
     * What is wrong with values given for a record: unknown names, values of the wrong type.
     *
     * @param array<mixed> $values
     *
     * @return list<string> problems, in English for the data API, by field name
     */
    public function problems(string $resource, array $values): array
    {
        $fields = [];
        foreach ($this->of($resource) as $field) {
            $fields[$field->getName()] = $field;
        }
        $problems = [];
        foreach ($values as $name => $value) {
            $field = $fields[$name] ?? null;
            if ($field === null) {
                $problems[] = sprintf('"%s" is not a custom field of %s (defined: %s).', $name, $resource, $fields === [] ? 'none' : implode(', ', array_keys($fields)));
                continue;
            }
            $expected = match ($field->getType()) {
                'number' => is_int($value) || is_float($value) ? null : 'a number',
                'boolean' => is_bool($value) ? null : 'true or false',
                'date' => is_string($value) && self::isDate($value) ? null : 'a date as YYYY-MM-DD',
                'choice' => is_string($value) && in_array($value, $field->getChoiceList(), true) ? null : 'one of: ' . implode(', ', $field->getChoiceList()),
                default => is_string($value) && mb_strlen($value) <= 255 ? null : 'a text of at most 255 characters',
            };
            if ($expected !== null) {
                $problems[] = sprintf('"%s" must be %s.', $name, $expected);
            }
        }

        return $problems;
    }

    private static function isDate(string $value): bool
    {
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return $date !== false && $date->format('Y-m-d') === $value;
    }

    /**
     * The definitions as the data API describes them.
     *
     * @return array<string, array{label: string, type: string, choices?: list<string>}>
     */
    public function describe(string $resource): array
    {
        $described = [];
        foreach ($this->of($resource) as $field) {
            $described[$field->getName()] = ['label' => $field->getLabel(), 'type' => $field->getType()] + ($field->getType() === 'choice' ? ['choices' => $field->getChoiceList()] : []);
        }

        return $described;
    }
}
