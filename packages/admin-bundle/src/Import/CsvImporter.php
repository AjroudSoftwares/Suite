<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Import;

use AjroudSoftwares\AdminBundle\Datagrid\ListQuery;
use AjroudSoftwares\AdminBundle\Field\Field;
use AjroudSoftwares\AdminBundle\Field\FieldType;
use AjroudSoftwares\AdminBundle\Form\FormErrors;
use AjroudSoftwares\AdminBundle\Form\CrudFormFactory;
use AjroudSoftwares\AdminBundle\Publishing\ApprovalGuard;
use AjroudSoftwares\AdminBundle\Publishing\LiveGuard;
use AjroudSoftwares\AdminBundle\Publishing\RevisionRecorder;
use AjroudSoftwares\AdminBundle\Resource\AdminResource;
use AjroudSoftwares\AdminBundle\Twig\LabelTranslator;
use Doctrine\DBAL\Exception as DbalException;
use Symfony\Component\Form\FormInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Imported rows → records, each one through the admin's form (create or edit): the same validation, relations,
 * choices and save hooks as a record typed in. ImportSettings say where each field comes from, how it is transformed
 * and whether rows create, update, create or update, or skip existing records (found by key fields). The check runs
 * the same import in a transaction rolled back at the end, so its counts are exact (duplicates within the file
 * included) and nothing is saved.
 *
 * @internal
 */
final readonly class CsvImporter
{
    public const int MAX_ROWS = 2000;

    /** Field types a column can fill; key fields must also be comparable as stored (no dates). */
    private const array FIELD_TYPES = [FieldType::Text, FieldType::Textarea, FieldType::RichText, FieldType::Email, FieldType::Url, FieldType::Integer, FieldType::Number, FieldType::Money, FieldType::Percent, FieldType::Boolean, FieldType::Choice, FieldType::Date, FieldType::DateTime, FieldType::Relation];
    private const array KEY_TYPES = [FieldType::Text, FieldType::Email, FieldType::Url, FieldType::Integer, FieldType::Number, FieldType::Choice, FieldType::Relation];

    public function __construct(
        private CrudFormFactory $forms,
        private ListQuery $lists,
        private LabelTranslator $labels,
        private ValueReader $values,
        private TranslatorInterface $translator,
        private ?LiveGuard $guard = null,
        private ?ApprovalGuard $approvals = null,
        private ?RevisionRecorder $revisions = null,
    ) {
    }

    /** @return array<string, Field> fields a column can fill, by name */
    public function fields(AdminResource $resource): array
    {
        $fields = [];
        foreach ($resource->formFields() as $field) {
            if ($field->isOnForm(true) && $field->getFormType() !== null && \in_array($field->type, self::FIELD_TYPES, true) && !($field->type === FieldType::Relation && $field->isMultiple())) {
                $fields[$field->name] = $field;
            }
        }

        return $fields;
    }

    /** @return array<string, Field> fields that can identify an existing record */
    public function keyFields(AdminResource $resource): array
    {
        return array_filter($this->fields($resource), static fn (Field $field): bool => !$field->hasPath() && \in_array($field->type, self::KEY_TYPES, true));
    }

    /**
     * Settings guessed from the headers: each field from the column titled like its name or label (any case, accents).
     *
     * @param list<string> $header
     */
    public function guess(AdminResource $resource, array $header): ImportSettings
    {
        $titles = [];
        foreach ($header as $title) {
            $titles[ValueReader::key($title)] ??= $title;
        }
        $fields = [];
        foreach ($this->fields($resource) as $name => $field) {
            $title = $titles[ValueReader::key($name)] ?? $titles[ValueReader::key($this->labels->field($resource, $field))] ?? null;
            if ($title !== null && !\in_array($title, array_column($fields, 'column'), true)) {
                $fields[$name] = ['column' => $title, 'value' => null, 'rules' => ''];
            }
        }

        return new ImportSettings($fields, keepFilled: true);
    }

    /**
     * Checks (dry run, nothing saved) or imports the rows. Lines are numbered as in the file (the header is line 1).
     *
     * @param list<string>       $header
     * @param array<int, list<string>> $rows rows by position (key 0 is line 2)
     * @param ?\Closure(int): ?object $match the existing record of a row, by its key; the key fields are tried when it has none
     *
     * @return array{valid: int, created: int, updated: int, skipped: int, errors: array<int, list<string>>, records: array<int, string>, changes: list<array{admin: string, id: string, before: array<string, mixed>|null, after: array<string, mixed>}>}
     */
    public function run(AdminResource $resource, array $header, array $rows, ImportSettings $settings, bool $save, ?\Closure $match = null): array
    {
        $fields = $this->fields($resource);
        $sources = array_intersect_key($settings->fields, $fields);
        $manager = $this->lists->manager($resource);
        $connection = $manager->getConnection();
        if (!$save) {
            $connection->beginTransaction();
        }
        $result = ['valid' => 0, 'created' => 0, 'updated' => 0, 'skipped' => 0, 'errors' => [], 'records' => [], 'changes' => []];
        $changes = []; // what an undo needs: records created (related ones too) and updated, with their values
        $track = $save ? function (AdminResource $related, object $record) use (&$changes): void {
            $changes[] = ['admin' => $related->name(), 'id' => $this->lists->identifierValue($related, $record), 'before' => null, 'after' => []];
        } : null;
        try {
            foreach (\array_slice($rows, 0, self::MAX_ROWS, true) as $index => $row) {
                $line = $index + 2;
                $named = [];
                foreach ($header as $column => $title) {
                    $named[$title] ??= $row[$column] ?? '';
                }
                [$data, $problems, $empty] = $this->values($resource, $fields, $sources, $named, $settings->createMissing, $track);
                $existing = $match !== null ? $match($index) : null;
                if ($existing === null && $settings->mode !== ImportSettings::CREATE && $problems === []) {
                    [$existing, $problems] = $this->existing($resource, $fields, $settings->keys, $data);
                    $problems = $match !== null ? [] : $problems; // told apart by the caller: an empty key means a new record
                }
                if ($problems === [] && $existing === null && $settings->mode === ImportSettings::UPDATE) {
                    $problems[] = $this->translator->trans('crud.import.not_found', [], 'AjroudAdmin');
                }
                if ($problems !== []) {
                    $result['errors'][$line] = $problems;
                    continue;
                }
                if ($existing !== null && $settings->mode === ImportSettings::SKIP) {
                    ++$result['skipped'];
                    $result['records'][$index] = $this->lists->identifierValue($resource, $existing);
                    continue;
                }
                $creating = $existing === null;
                if (!$creating && $settings->keepFilled) {
                    $data = array_diff_key($data, array_flip($empty));
                }
                $entity = $existing ?? $resource->admin->createEntity($resource->metadata->entity);
                $form = $this->forms->create($resource, $entity, $creating, csrf: false);
                $before = $creating ? null : ImportUndo::snapshot($form, array_keys($data));
                $form->submit($data, false);
                if (!$creating) {
                    $this->guard?->refuse($resource, $entity, $form);
                }
                if (!$form->isValid()) {
                    $result['errors'][$line] = $this->errors($form);
                    if (!$creating) {
                        $manager->refresh($entity); // the form wrote the rejected values into it
                    }
                    continue;
                }
                ++$result['valid'];
                $this->approvals?->reopen($resource, $entity, $creating ? [] : $this->approvals->ended($resource, $entity, $form));
                $hooks = $save ? [$resource->admin, ...array_values($resource->extensions)] : [];
                foreach ($hooks as $hook) {
                    $hook->beforeSave($entity, $creating);
                }
                try {
                    $manager->persist($entity);
                    $manager->flush(); // also in a check: later lines see the records of earlier ones
                } catch (DbalException $exception) {
                    $result['errors'][$line] = [$this->translator->trans('crud.import.stopped', ['%error%' => $exception->getMessage()], 'AjroudAdmin')];
                    --$result['valid'];
                    break; // the entity manager is closed
                }
                foreach ($hooks as $hook) {
                    $hook->afterSave($entity, $creating);
                }
                ++$result[$creating ? 'created' : 'updated'];
                $result['records'][$index] = $this->lists->identifierValue($resource, $entity);
                if ($save) {
                    $this->revisions?->recordNow($resource, $entity, $creating ? RevisionRecorder::CREATED : RevisionRecorder::IMPORTED);
                    $after = ImportUndo::snapshot($this->forms->create($resource, $entity), array_keys($data));
                    $changes[] = ['admin' => $resource->name(), 'id' => $this->lists->identifierValue($resource, $entity), 'before' => $before, 'after' => $after];
                }
            }
        } finally {
            if (!$save) {
                if ($connection->isTransactionActive()) {
                    $connection->rollBack();
                }
                $manager->clear();
            }
        }

        $result['changes'] = $changes;

        return $result;
    }

    /**
     * The form data of a row, the cells that could not be read, and the fields whose cell is empty.
     *
     * @param array<string, Field>                                                 $fields
     * @param array<string, array{column: ?string, value: ?string, rules: string}> $sources
     * @param array<string, string>                                                $named   the row by column title
     * @param ?\Closure(AdminResource, object): void                               $created called with each related record created
     *
     * @return array{0: array<string, ?string>, 1: list<string>, 2: list<string>}
     */
    public function values(AdminResource $resource, array $fields, array $sources, array $named, bool $createMissing, ?\Closure $created): array
    {
        $data = [];
        $problems = [];
        $empty = [];
        foreach ($sources as $name => $source) {
            $raw = $source['column'] !== null ? ($named[$source['column']] ?? '') : (string) $source['value'];
            try {
                $value = ValueTransformer::apply($raw, $source['rules'], $named);
                if (trim($value) === '') {
                    $empty[] = $name;
                }
                $data[$name] = $this->values->read($fields[$name], $value, ValueTransformer::lookup($source['rules']), $createMissing, $created);
            } catch (\UnexpectedValueException) {
                $problems[] = \sprintf('%s: "%s"', $this->labels->field($resource, $fields[$name]), $raw);
            }
        }

        return [$data, $problems, $empty];
    }

    /**
     * The record the key fields of a row point to (null when none), and the keys missing from the row.
     *
     * @param array<string, Field>   $fields
     * @param list<string>           $keys
     * @param array<string, ?string> $data
     *
     * @return array{0: ?object, 1: list<string>}
     */
    public function existing(AdminResource $resource, array $fields, array $keys, array $data): array
    {
        $criteria = [];
        $problems = [];
        foreach ($keys as $key) {
            if (!isset($fields[$key])) {
                continue;
            }
            if (($data[$key] ?? null) === null) {
                $problems[] = $this->translator->trans('crud.import.missing_key', ['%field%' => $this->labels->field($resource, $fields[$key])], 'AjroudAdmin');
                continue;
            }
            $criteria[$key] = $data[$key];
        }
        if ($problems !== [] || $criteria === []) {
            return [null, $problems];
        }

        return [$this->lists->manager($resource)->getRepository($resource->metadata->entity)->findOneBy($criteria), []];
    }

    /**
     * @param FormInterface<object> $form
     *
     * @return list<string>
     */
    public function errors(FormInterface $form): array
    {
        $errors = [];
        foreach (FormErrors::of($form) as $error) {
            $label = $error->getOrigin()?->getConfig()->getOption('label');
            $errors[] = (\is_string($label) && $label !== '' ? $label . ': ' : '') . $error->getMessage();
        }

        return $errors;
    }
}
