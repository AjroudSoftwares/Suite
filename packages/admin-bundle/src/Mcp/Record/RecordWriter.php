<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Mcp\Record;

use AjroudSoftwares\AdminBundle\Change\HeldChanges;
use AjroudSoftwares\AdminBundle\Config\Action;
use AjroudSoftwares\AdminBundle\Datagrid\ListQuery;
use AjroudSoftwares\AdminBundle\Form\FormErrors;
use AjroudSoftwares\AdminBundle\Form\CrudFormFactory;
use AjroudSoftwares\AdminBundle\Form\RecordSaver;
use AjroudSoftwares\AdminBundle\Mcp\AccessLevel;
use AjroudSoftwares\AdminBundle\Mcp\CurrentAgent;
use AjroudSoftwares\AdminBundle\Mcp\Server\ToolGate;
use AjroudSoftwares\AdminBundle\Mcp\ToolError;
use AjroudSoftwares\AdminBundle\Publishing\LiveGuard;
use AjroudSoftwares\AdminBundle\Resource\AdminResource;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Creates and changes records through the admin's own form: same fields, validation, HTML cleaning and save hooks.
 * With the "drafts" level, whatever is or would become public is held for a person instead of saved.
 *
 * @internal
 */
final readonly class RecordWriter
{
    public function __construct(
        private RecordInput $input,
        private ListQuery $lists,
        private CrudFormFactory $forms,
        private RecordSaver $saver,
        private HeldChanges $held,
        private CurrentAgent $agent,
        private ToolGate $gate,
        private RecordReader $reader,
        private UrlGeneratorInterface $urls,
        private ?LiveGuard $live = null,
    ) {
    }

    /**
     * @param string|null  $id     null to create a record
     * @param array<mixed> $values
     *
     * @return array<string, mixed>
     *
     * @throws ToolError
     */
    public function write(AdminResource $resource, ?string $id, array $values): array
    {
        $creating = $id === null;
        $rules = $resource->config->agents();
        // With a workflow only a person puts something online, whatever the level.
        $workflow = $resource->config->getPublishing() !== null;
        $drafts = $workflow || !$this->gate->level($resource->name())->includes(AccessLevel::Write);
        $record = $creating ? $resource->admin->createEntity($resource->metadata->entity) : $this->lists->find($resource, $id) ?? throw AdminTools::unknownRecord($resource, $id);
        $inputs = $this->input->toForm($resource, $values, $creating);
        if ($drafts && $creating) {
            $rules->prepareDraft($record);
        }
        $pending = $drafts && !$creating ? $this->held->pending($resource->name(), $id, $this->agent->username(), $this->agent->app()) : null;
        $inputs += $pending !== null ? $this->input->stillAllowed($resource, $pending->values) : [];
        // Before the form writes into the record: a change that would unpublish it is a change to something public.
        $public = $drafts && !$creating && ($workflow ? $this->live?->touchesLive($resource, $record, array_keys($inputs)) === true : $rules->isPublic($record));

        $manager = $this->lists->manager($resource);
        try {
            $form = $this->forms->create($resource, $record, $creating, csrf: false);
            $form->submit($inputs, false);
            $errors = self::errors($form);
            if ($errors !== []) {
                throw new ToolError('Nothing was saved: the form refused these fields. Correct them and call again.', ['fields' => $errors]);
            }
            if ($public || ($drafts && !$workflow && $rules->isPublic($record))) {
                $manager->clear(); // the form changed the record in memory: forget it, the live version stays
                $change = $this->held->hold($resource->name(), $id, $inputs, $pending?->getId(), $this->agent->username(), $this->agent->app());

                return $this->waiting($resource, $id, $change);
            }
            $ended = $this->saver->save($resource, $record, $form, $creating);
        } catch (\Throwable $e) {
            $manager->clear(); // nothing half-changed may be saved by a later flush
            throw $e;
        }
        if ($pending !== null) {
            $this->held->remove((int) $pending->getId());
        }

        return ['status' => $creating ? 'created' : 'saved']
            + ($ended !== [] ? ['message' => 'Saved. It was approved or planned, so it went back to review: a person must read it and approve it again.'] : [])
            + $this->reader->read($resource, $record);
    }

    /** @return array<string, mixed> */
    private function waiting(AdminResource $resource, ?string $id, int $change): array
    {
        $route = $resource->metadata->routeName($id === null ? Action::New : Action::Edit);

        return ['status' => 'waiting']
            + ($id !== null ? ['id' => $id] : [])
            + [
                'message' => 'Not saved: this would be public at once. The change waits for a person, who opens it in the admin, reads it and saves it. Give them the link. Until then the current version stays online.',
                'review_url' => $this->urls->generate($route, ($id !== null ? ['id' => $id] : []) + [HeldChanges::PARAMETER => $change], UrlGeneratorInterface::ABSOLUTE_URL),
            ];
    }

    /**
     * @param FormInterface<mixed> $form
     *
     * @return array<string, string> by field, "" for the record as a whole
     */
    private static function errors(FormInterface $form): array
    {
        $errors = [];
        foreach (FormErrors::of($form) as $error) {
            $origin = $error->getOrigin();
            while ($origin !== null && $origin->getParent() !== null && $origin->getParent() !== $form) {
                $origin = $origin->getParent();
            }
            $name = $origin !== null && $origin !== $form ? RecordInput::nameOf($origin->getName()) : 'record';
            $errors[$name] = trim(($errors[$name] ?? '') . ' ' . $error->getMessage());
        }

        return $errors;
    }
}
