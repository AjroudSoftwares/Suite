<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Import;

use AjroudSoftwares\AdminBundle\Datagrid\ListQuery;
use AjroudSoftwares\AdminBundle\Form\CrudFormFactory;
use AjroudSoftwares\AdminBundle\Resource\AdminResource;
use AjroudSoftwares\AdminBundle\Publishing\ApprovalGuard;
use AjroudSoftwares\AdminBundle\Publishing\LiveGuard;
use AjroudSoftwares\AdminBundle\Publishing\RevisionRecorder;
use AjroudSoftwares\AdminBundle\Resource\ResourceRegistry;
use AjroudSoftwares\AdminBundle\Upload\RecordFiles;
use Doctrine\DBAL\Exception as DbalException;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Mapping\ClassMetadata;
use Symfony\Component\Form\FormInterface;

/**
 * Undoes an import, last change first: deletes the records it created and puts back the form values of the records it
 * updated. A record changed since the import (its values are no longer the imported ones), or still referenced by
 * another record, is left alone and counted as kept.
 *
 * @internal
 */
final readonly class ImportUndo
{
    public function __construct(
        private ResourceRegistry $registry,
        private CrudFormFactory $forms,
        private ListQuery $lists,
        private RecordFiles $files,
        private ?LiveGuard $guard = null,
        private ?ApprovalGuard $approvals = null,
        private ?RevisionRecorder $revisions = null,
    ) {
    }

    /**
     * The view values of some fields of a form, as the edit page would show them (and accept them back).
     *
     * @param FormInterface<object> $form
     * @param list<string>          $names
     *
     * @return array<string, mixed>
     */
    public static function snapshot(FormInterface $form, array $names): array
    {
        $values = [];
        foreach ($names as $name) {
            if ($form->has($name)) {
                $values[$name] = self::plain($form->get($name)->getViewData());
            }
        }

        return $values;
    }

    /** @return array{undone: int, kept: int} */
    public function undo(ImportRun $run): array
    {
        $undone = 0;
        $kept = 0;
        $broken = false;
        foreach (array_reverse($run->changes) as $change) {
            if ($broken || !$this->registry->has($change['admin'])) {
                ++$kept;
                continue;
            }
            $resource = $this->registry->get($change['admin']);
            $entity = $this->lists->find($resource, $change['id']);
            if ($entity === null) {
                $change['before'] === null ? ++$undone : ++$kept; // a created record already deleted is undone
                continue;
            }
            $manager = $this->lists->manager($resource);
            $form = $this->forms->create($resource, $entity, csrf: false);
            if (self::snapshot($form, array_keys($change['after'])) != $change['after']) { // loose: 1 and "1" are the same value
                ++$kept;
                continue;
            }
            if ($change['before'] === null) {
                if ($this->isReferenced($manager, $entity)) {
                    ++$kept;
                    continue;
                }
                $manager->remove($entity);
            } else {
                $form->submit($change['before'], false);
                $this->guard?->refuse($resource, $entity, $form);
                if (!$form->isValid()) {
                    $manager->refresh($entity);
                    ++$kept;
                    continue;
                }
                $this->approvals?->reopen($resource, $entity, $this->approvals->ended($resource, $entity, $form));
            }
            try {
                $this->files->flushDeletions($manager);
                if ($change['before'] !== null) {
                    $this->revisions?->recordNow($resource, $entity, RevisionRecorder::IMPORTED);
                }
                ++$undone;
            } catch (DbalException) {
                ++$kept;
                $broken = true; // the entity manager is closed
            }
        }

        return ['undone' => $undone, 'kept' => $kept];
    }

    /** Whether another record points to this one (SQLite does not always enforce foreign keys). */
    private function isReferenced(EntityManagerInterface $manager, object $entity): bool
    {
        $class = $manager->getClassMetadata($entity::class)->getName();
        foreach ($manager->getMetadataFactory()->getAllMetadata() as $metadata) {
            if ($metadata->isMappedSuperclass || $metadata->isEmbeddedClass) {
                continue;
            }
            foreach ($metadata->getAssociationMappings() as $name => $association) {
                if (!$association->isOwningSide() || !is_a($class, $association->targetEntity, true)) {
                    continue;
                }
                $condition = ($association->type() & ClassMetadata::TO_MANY) !== 0 ? ':record MEMBER OF r.' . $name : 'r.' . $name . ' = :record';
                $count = $manager->createQueryBuilder()->select('COUNT(r)')->from($metadata->getName(), 'r')
                    ->where($condition)->setParameter('record', $entity)->getQuery()->getSingleScalarResult();
                if (is_numeric($count) && $count > 0) {
                    return true;
                }
            }
        }

        return false;
    }

    private static function plain(mixed $value): mixed
    {
        return match (true) {
            $value === null, \is_scalar($value) => $value,
            \is_array($value) => array_map(self::plain(...), $value),
            $value instanceof \Stringable => (string) $value,
            default => null,
        };
    }
}
