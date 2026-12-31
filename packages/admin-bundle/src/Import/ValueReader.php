<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Import;

use AjroudSoftwares\AdminBundle\Config\Action;
use AjroudSoftwares\AdminBundle\Datagrid\ListQuery;
use AjroudSoftwares\AdminBundle\Field\Field;
use AjroudSoftwares\AdminBundle\Field\FieldType;
use AjroudSoftwares\AdminBundle\Form\CrudFormFactory;
use AjroudSoftwares\AdminBundle\Resource\AdminResource;
use AjroudSoftwares\AdminBundle\Resource\ResourceRegistry;
use AjroudSoftwares\AdminBundle\Twig\LabelTranslator;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

/**
 * Turns an import cell into the value the admin's form expects, leniently: dates as 2026-12-31, 31/12/2026 or an Excel
 * serial number, decimal commas, yes/no in the languages of the interface, choices by value or label, related records by
 * id, by a chosen field (`find:email`) or by their first text field, created when missing if asked
 * and if the user may create them in their own admin.
 *
 * @internal
 */
final readonly class ValueReader
{
    private const array TRUE = ['1', 'yes', 'y', 'true', 'oui', 'o', 'vrai', 'x', 'نعم', 'si', 'ja', 'sim', 'wahr', 'vero', 'verdadero', 'verdadeiro'];
    private const array FALSE = ['0', 'no', 'n', 'false', 'non', 'faux', 'لا', 'nein', 'nao', 'falsch', 'falso'];

    public function __construct(
        private ListQuery $lists,
        private ResourceRegistry $registry,
        private LabelTranslator $labels,
        private CrudFormFactory $forms,
        private AuthorizationCheckerInterface $security,
    ) {
    }

    /**
     * The value the form expects; null for an empty cell (or an unticked box).
     *
     * @param string|null $lookup        field a related record is found by (null: id, then its first text field)
     * @param bool        $createMissing create a related record that is not found (by the lookup field)
     * @param ?\Closure(AdminResource, object): void $created called with each related record created
     *
     * @throws \UnexpectedValueException when the cell cannot be read
     */
    public function read(Field $field, string $value, ?string $lookup = null, bool $createMissing = false, ?\Closure $created = null): ?string
    {
        if ($value === '') {
            return null;
        }
        $converted = match ($field->type) {
            FieldType::Boolean => \in_array(mb_strtolower($value), self::TRUE, true) ? '1' : (\in_array(mb_strtolower($value), self::FALSE, true) ? null : false),
            FieldType::Integer => preg_match('/^-?\d+$/', str_replace([' ', "\u{A0}"], '', $value)) === 1 ? str_replace([' ', "\u{A0}"], '', $value) : false,
            FieldType::Number, FieldType::Money, FieldType::Percent => self::number($value),
            FieldType::Date => self::date($value, false),
            FieldType::DateTime => self::date($value, true),
            FieldType::Choice => $this->choice($field, $value),
            FieldType::Relation => $this->relation($field, $value, $lookup, $createMissing, $created),
            default => $value,
        };

        return $converted === false ? throw new \UnexpectedValueException($value) : $converted;
    }

    /** A number written with spaces, a decimal comma or point, a currency or percent sign; false if it is not one. */
    public static function number(string $value): string|false
    {
        $value = str_replace([' ', "\u{A0}", "\u{202F}", '%'], '', preg_replace('/[^\d,.\-%\s]/u', '', $value) ?? '');
        if (str_contains($value, ',') && str_contains($value, '.')) {
            $value = strrpos($value, ',') > strrpos($value, '.') ? str_replace(['.', ','], ['', '.'], $value) : str_replace(',', '', $value);
        } else {
            $value = str_replace(',', '.', $value);
        }

        return is_numeric($value) ? $value : false;
    }

    private static function date(string $value, bool $time): string|false
    {
        if (preg_match('/^\d{5}(\.\d+)?$/', $value) === 1) { // Excel serial number (days since 1899-12-30)
            $date = new \DateTimeImmutable('1899-12-30')->modify(\sprintf('+%d seconds', (int) round((float) $value * 86400)));

            return $date->format($time ? 'Y-m-d\TH:i' : 'Y-m-d');
        }
        foreach (['Y-m-d H:i:s', 'Y-m-d H:i', 'Y-m-d\TH:i', 'Y-m-d', 'd/m/Y H:i', 'd/m/Y', 'd.m.Y', 'd-m-Y'] as $format) {
            $date = \DateTimeImmutable::createFromFormat('!' . $format, $value);
            if ($date !== false && $date->format($format) === $value) {
                return $date->format($time ? 'Y-m-d\TH:i' : 'Y-m-d');
            }
        }

        return false;
    }

    private function choice(Field $field, string $value): string|false
    {
        $choices = $field->getChoices();
        if (\is_string($choices)) {
            foreach ($choices::cases() as $case) {
                if (\in_array(self::key($value), [self::key((string) $case->value), self::key($case->name)], true)) {
                    return (string) $case->value;
                }
            }

            return false;
        }
        foreach ($choices ?? [] as $choice => $label) {
            if (\in_array(self::key($value), [self::key((string) $choice), self::key($this->labels->text($label))], true)) {
                return (string) $choice;
            }
        }

        return false;
    }

    /** By its id, in the admin of the relation or, for a parent class, in the admin of any subclass. */
    private function byIdentifier(string $target, AdminResource $resource, string $value): ?object
    {
        $record = $this->lists->find($resource, $value);
        foreach ($record === null && $resource->metadata->entity !== $target ? $this->registry->all() : [] as $metadata) {
            if (is_a($metadata->entity, $target, true)) {
                $record ??= $this->lists->find($this->registry->get($metadata->name), $value);
            }
        }

        return $record;
    }

    /** The id of the related record, found by id, by the lookup field or by the target's first text field. */
    /** @param ?\Closure(AdminResource, object): void $created */
    private function relation(Field $field, string $value, ?string $lookup, bool $createMissing, ?\Closure $created): string|false
    {
        $target = $field->getTargetEntity();
        $metadata = $target !== null ? $this->registry->forEntity($target) : null;
        // A relation to an abstract parent (a client or a prospect): the first admin of a subclass.
        $metadata ??= array_find($this->registry->all(), static fn ($m): bool => $target !== null && is_a($m->entity, $target, true));
        if ($target === null || $metadata === null) {
            return false;
        }
        $resource = $this->registry->get($metadata->name);
        $manager = $this->lists->manager($resource);
        $by = $lookup ?? array_find($resource->fields, static fn (Field $f): bool => $f->type === FieldType::Text || $f->type === FieldType::Email)?->name;
        if ($by !== null && !$manager->getClassMetadata($target)->hasField($by)) {
            return false;
        }
        $record = $lookup === null ? $this->byIdentifier($target, $resource, $value) : null;
        if ($record === null && $by !== null) {
            $repository = $manager->getRepository($target); // the relation's class: a parent class finds every subclass
            $found = $repository->findOneBy([$by => $value]) ?? $repository->createQueryBuilder('r')
                ->where(\sprintf('LOWER(r.%s) = :value', $by))->setParameter('value', mb_strtolower(trim($value)))
                ->setMaxResults(1)->getQuery()->getOneOrNullResult();
            $record = \is_object($found) ? $found : null;
        }
        if ($record === null && $createMissing && $by !== null && $this->security->isGranted($metadata->attribute(Action::New))) {
            $record = $this->create($resource, $by, $value);
            if ($record !== null && $created !== null) {
                $created($resource, $record);
            }
        }

        return $record !== null ? $this->lists->identifierValue($resource, $record) : false;
    }

    /** A related record created through its admin's form with the one field known; null if the form refuses it. */
    private function create(AdminResource $resource, string $field, string $value): ?object
    {
        $entity = $resource->admin->createEntity($resource->metadata->entity);
        $form = $this->forms->create($resource, $entity, true, csrf: false);
        $form->submit([$field => $value], false);
        if (!$form->isValid()) {
            return null;
        }
        $manager = $this->lists->manager($resource);
        $manager->persist($entity);
        $manager->flush();

        return $entity;
    }

    /** Lower case, without accents, spaces or punctuation: how headers, labels and choices are compared. */
    public static function key(string $text): string
    {
        $text = mb_strtolower(trim($text));
        $ascii = preg_match('/^[\p{Latin}\p{N}\p{P}\p{Zs}]*$/u', $text) === 1 ? iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $text) : false;

        return preg_replace('/[^\p{L}\p{N}]/u', '', \is_string($ascii) && $ascii !== '' ? $ascii : $text) ?? $text;
    }
}
