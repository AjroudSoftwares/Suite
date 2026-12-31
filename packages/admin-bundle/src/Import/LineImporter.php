<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Import;

use AjroudSoftwares\AdminBundle\Datagrid\ListQuery;
use AjroudSoftwares\AdminBundle\Field\Field;
use AjroudSoftwares\AdminBundle\Field\FieldType;
use AjroudSoftwares\AdminBundle\Form\CrudFormFactory;
use AjroudSoftwares\AdminBundle\Publishing\ApprovalGuard;
use AjroudSoftwares\AdminBundle\Publishing\LiveGuard;
use AjroudSoftwares\AdminBundle\Publishing\RevisionRecorder;
use AjroudSoftwares\AdminBundle\Resource\AdminResource;
use AjroudSoftwares\AdminBundle\Resource\ResourceRegistry;
use Doctrine\DBAL\Exception as DbalException;
use Symfony\Component\PropertyAccess\PropertyAccessorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Imports documents with lines (an invoice and its items) from rows grouped by a document key: the first row of a
 * group fills the document through its admin's form, each row of the group adds a record of a `children` field
 * through the child admin's form. A document is saved with all its lines or not at all. Lines are added to the
 * documents the import creates; an existing document (update modes) gets its fields updated and keeps its lines.
 *
 * @internal
 */
final readonly class LineImporter
{
    public function __construct(
        private CsvImporter $importer,
        private CrudFormFactory $forms,
        private ListQuery $lists,
        private ResourceRegistry $registry,
        private PropertyAccessorInterface $properties,
        private TranslatorInterface $translator,
        private ?LiveGuard $guard = null,
        private ?ApprovalGuard $approvals = null,
        private ?RevisionRecorder $revisions = null,
    ) {
    }

    /**
     * Children fields whose records can be imported as lines, with the child admin, the field pointing back to the
     * document, and the child fields a column can fill.
     *
     * @return array<string, array{field: Field, resource: AdminResource, mappedBy: string, fields: array<string, Field>}>
     */
    public function lineFields(AdminResource $resource): array
    {
        $owner = $this->registry->classMetadata($resource->metadata->entity);
        $lines = [];
        foreach ($resource->fields as $field) {
            $target = $field->getTargetEntity();
            $metadata = $target !== null ? $this->registry->forEntity($target) : null;
            if ($field->type !== FieldType::Children || $metadata === null || !$owner->hasAssociation($field->name) || !$owner->isAssociationInverseSide($field->name)) {
                continue;
            }
            $child = $this->registry->get($metadata->name);
            $mappedBy = $owner->getAssociationMappedByTargetField($field->name);
            $fields = array_diff_key($this->importer->fields($child), [$mappedBy => true]);
            if ($fields !== [] && $child->isEnabled(\AjroudSoftwares\AdminBundle\Config\Action::New)) {
                $lines[$field->name] = ['field' => $field, 'resource' => $child, 'mappedBy' => $mappedBy, 'fields' => $fields];
            }
        }

        return $lines;
    }

    /**
     * Adds lines to guessed settings when the header names at least two fields of a children admin.
     *
     * @param list<string> $header
     */
    public function guess(AdminResource $resource, array $header, ImportSettings $settings): ImportSettings
    {
        $best = null;
        foreach ($this->lineFields($resource) as $name => $line) {
            $sources = array_intersect_key($this->importer->guess($line['resource'], $header)->fields, $line['fields']);
            if (\count($sources) >= 2 && \count($sources) > \count($best['fields'] ?? [])) {
                $best = ['field' => $name, 'group' => null, 'fields' => $sources];
            }
        }

        return $best === null ? $settings : new ImportSettings($settings->fields, $settings->mode, $settings->keys, $settings->createMissing, $best, $settings->keepFilled);
    }

    /**
     * Checks (dry run) or imports grouped rows, as CsvImporter::run() does for flat ones; also counts the lines.
     *
     * @param list<string>       $header
     * @param array<int, list<string>> $rows rows by position (key 0 is line 2)
     *
     * @return array{valid: int, created: int, updated: int, skipped: int, lines: int, errors: array<int, list<string>>, changes: list<array{admin: string, id: string, before: array<string, mixed>|null, after: array<string, mixed>}>}
     */
    public function run(AdminResource $resource, array $header, array $rows, ImportSettings $settings, bool $save): array
    {
        $line = $this->lineFields($resource)[$settings->lines['field'] ?? ''] ?? null;
        if ($line === null || $settings->lines === null) {
            throw new \InvalidArgumentException('No such children field.');
        }
        $child = $line['resource'];
        $fields = $this->importer->fields($resource);
        $sources = array_intersect_key($settings->fields, $fields);
        $childSources = array_intersect_key($settings->lines['fields'], $line['fields']);
        $manager = $this->lists->manager($resource);
        $connection = $manager->getConnection();
        if (!$save) {
            $connection->beginTransaction();
        }
        $result = ['valid' => 0, 'created' => 0, 'updated' => 0, 'skipped' => 0, 'lines' => 0, 'errors' => [], 'changes' => []];
        $changes = [];
        $track = $save ? function (AdminResource $related, object $record) use (&$changes): void {
            $changes[] = ['admin' => $related->name(), 'id' => $this->lists->identifierValue($related, $record), 'before' => null, 'after' => []];
        } : null;
        try {
            foreach (self::groups($header, \array_slice($rows, 0, CsvImporter::MAX_ROWS, true), $settings->lines['group']) as $group) {
                $first = array_key_first($group);
                [$data, $problems, $empty] = $this->importer->values($resource, $fields, $sources, $group[$first], $settings->createMissing, $track);
                $existing = null;
                if ($settings->mode !== ImportSettings::CREATE && $problems === []) {
                    [$existing, $problems] = $this->importer->existing($resource, $fields, $settings->keys, $data);
                }
                if ($problems === [] && $existing === null && $settings->mode === ImportSettings::UPDATE) {
                    $problems[] = $this->translator->trans('crud.import.not_found', [], 'AjroudAdmin');
                }
                if ($problems !== []) {
                    $result['errors'] += $this->reject($group, [$first => $problems]);
                    continue;
                }
                if ($existing !== null && $settings->mode === ImportSettings::SKIP) {
                    ++$result['skipped'];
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
                $lineErrors = $form->isValid() ? [] : [$first => $this->importer->errors($form)];
                $children = [];
                if ($creating && $lineErrors === []) {
                    $manager->persist($entity); // managed, so that the line forms accept it as their document
                }
                foreach ($creating && $lineErrors === [] ? $group : [] as $number => $named) {
                    [$lineData, $lineProblems] = $this->importer->values($child, $line['fields'], $childSources, $named, $settings->createMissing, $track);
                    $record = $child->admin->createEntity($child->metadata->entity);
                    $this->properties->setValue($record, $line['mappedBy'], $entity);
                    if (isset($line['fields']['position']) && !isset($childSources['position']) && $this->properties->isWritable($record, 'position')) {
                        $this->properties->setValue($record, 'position', \count($children) + 1);
                    }
                    $lineForm = $this->forms->create($child, $record, true, csrf: false);
                    $lineForm->submit($lineData, false);
                    if ($lineProblems !== [] || !$lineForm->isValid()) {
                        $lineErrors[$number] = [...$lineProblems, ...$this->importer->errors($lineForm)];
                    }
                    $children[] = [$record, array_keys($lineData)];
                }
                if ($lineErrors !== []) {
                    $result['errors'] += $this->reject($group, $lineErrors);
                    $creating ? $manager->detach($entity) : $manager->refresh($entity);
                    continue;
                }
                ++$result['valid'];
                $this->approvals?->reopen($resource, $entity, $creating ? [] : $this->approvals->ended($resource, $entity, $form));
                $hooks = $save ? [$resource->admin, ...array_values($resource->extensions)] : [];
                $childHooks = $save ? [$child->admin, ...array_values($child->extensions)] : [];
                foreach ($hooks as $hook) {
                    $hook->beforeSave($entity, $creating);
                }
                if ($children !== []) {
                    $this->properties->setValue($entity, $line['field']->name, array_column($children, 0)); // adders keep both sides in sync
                }
                foreach ($children as [$record]) {
                    foreach ($childHooks as $hook) {
                        $hook->beforeSave($record, true);
                    }
                    $manager->persist($record);
                }
                try {
                    $manager->persist($entity);
                    $manager->flush();
                } catch (DbalException $exception) {
                    $result['errors'][$first] = [$this->translator->trans('crud.import.stopped', ['%error%' => $exception->getMessage()], 'AjroudAdmin')];
                    --$result['valid'];
                    break;
                }
                foreach ($hooks as $hook) {
                    $hook->afterSave($entity, $creating);
                }
                foreach ($children as [$record]) {
                    foreach ($childHooks as $hook) {
                        $hook->afterSave($record, true);
                    }
                }
                ++$result[$creating ? 'created' : 'updated'];
                $result['lines'] += \count($children);
                if ($save) {
                    $this->revisions?->recordNow($resource, $entity, $creating ? RevisionRecorder::CREATED : RevisionRecorder::IMPORTED);
                    $changes[] = ['admin' => $resource->name(), 'id' => $this->lists->identifierValue($resource, $entity), 'before' => $before, 'after' => ImportUndo::snapshot($this->forms->create($resource, $entity), array_keys($data))];
                    foreach ($children as [$record, $names]) {
                        $this->revisions?->recordNow($child, $record, RevisionRecorder::CREATED);
                        $changes[] = ['admin' => $child->name(), 'id' => $this->lists->identifierValue($child, $record), 'before' => null, 'after' => ImportUndo::snapshot($this->forms->create($child, $record), $names)];
                    }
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
     * Rows grouped into documents, by file line number (the header is line 1): rows with the same value in the group
     * column, or an empty one after the first row of a group, belong together. Without a group column, each row is a
     * document with one line.
     *
     * @param list<string>       $header
     * @param array<int, list<string>> $rows rows by position (key 0 is line 2)
     *
     * @return list<non-empty-array<int, array<string, string>>>
     */
    public static function groups(array $header, array $rows, ?string $column): array
    {
        $groups = [];
        $keys = [];
        $current = null;
        foreach ($rows as $index => $row) {
            $named = [];
            foreach ($header as $position => $title) {
                $named[$title] ??= $row[$position] ?? '';
            }
            $key = $column !== null ? trim($named[$column] ?? '') : '';
            if ($column === null || ($key === '' && $current === null)) {
                $groups[] = [$index + 2 => $named];
                $current = null;
                continue;
            }
            if ($key !== '') {
                $current = $keys[$key] ??= \count($groups);
            }
            $groups[$current][$index + 2] = $named;
        }

        return array_values($groups);
    }

    /**
     * Errors for every line of a rejected group: its own problems, or that its document was rejected.
     *
     * @param array<int, array<string, string>> $group
     * @param array<int, list<string>>          $problems
     *
     * @return array<int, list<string>>
     */
    private function reject(array $group, array $problems): array
    {
        $first = (int) array_key_first($group);
        $errors = [];
        foreach (array_keys($group) as $number) {
            $errors[$number] = $problems[$number] ?? [$this->translator->trans('crud.import.document_rejected', ['%line%' => $first], 'AjroudAdmin')];
        }

        return $errors;
    }
}
