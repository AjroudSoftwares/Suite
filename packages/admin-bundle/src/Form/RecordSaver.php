<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Form;

use AjroudSoftwares\AdminBundle\Datagrid\ListQuery;
use AjroudSoftwares\AdminBundle\Media\MediaLibrary;
use AjroudSoftwares\AdminBundle\Publishing\ApprovalGuard;
use AjroudSoftwares\AdminBundle\Publishing\RevisionRecorder;
use AjroudSoftwares\AdminBundle\Publishing\RevisionSource;
use AjroudSoftwares\AdminBundle\Resource\AdminResource;
use AjroudSoftwares\AdminBundle\Upload\RecordFiles;
use Symfony\Component\Form\FormInterface;

/**
 * Saves the record of a valid admin form: beforeSave() hooks, the record and its translations in one transaction,
 * then afterSave() hooks. When it fails, nothing is saved and the files uploaded by the form are deleted.
 *
 * @internal
 */
final readonly class RecordSaver
{
    public function __construct(
        private ListQuery $lists,
        private TranslationFields $translations,
        private UploadFields $uploads,
        private RecordFiles $files,
        private ?RevisionRecorder $revisions = null,
        private ?MediaLibrary $library = null,
        private ?ApprovalGuard $approvals = null,
    ) {
    }

    /**
     * @param FormInterface<mixed> $form
     *
     * @return list<string> languages whose approval or plan ended, because the user may not publish
     */
    public function save(AdminResource $resource, object $entity, FormInterface $form, bool $creating, ?RevisionSource $source = null): array
    {
        $hooks = [$resource->admin, ...array_values($resource->extensions)];
        $manager = $this->lists->manager($resource);
        $ended = $creating ? [] : $this->approvals?->ended($resource, $entity, $form) ?? [];
        $uploads = $this->uploads->apply($resource, $entity, $form);
        $released = [];
        try {
            $manager->wrapInTransaction(function () use ($manager, $resource, $entity, $form, $creating, $hooks, $source, $ended, &$released): void {
                $this->approvals?->reopen($resource, $entity, $ended);
                foreach ($hooks as $hook) {
                    $hook->beforeSave($entity, $creating);
                }
                $manager->persist($entity);
                $manager->flush(); // translations need the record's id
                $this->translations->save($resource, $entity, $form); // flushed with the commit
                if ($this->revisions !== null && $resource->config->getRevisions() !== null) {
                    $manager->flush(); // the version is read back with its translations
                    $released = $this->revisions->record($resource, $entity, $source->event ?? ($creating ? RevisionRecorder::CREATED : RevisionRecorder::UPDATED), $source?->note, $source?->app);
                }
            });
        } catch (\Throwable $e) {
            $this->files->discard($uploads->stored);

            throw $e;
        }
        foreach ($uploads->names as $file => $name) {
            $this->library?->add((string) $file, $name);
        }
        $this->files->deleteUnused([...$uploads->replaced, ...$released]);
        foreach ($hooks as $hook) {
            $hook->afterSave($entity, $creating);
        }

        return $ended;
    }
}
