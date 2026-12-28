<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Publishing;

use AjroudSoftwares\AdminBundle\Datagrid\ListQuery;
use AjroudSoftwares\AdminBundle\Form\CrudFormFactory;
use AjroudSoftwares\AdminBundle\Mcp\CurrentAgent;
use AjroudSoftwares\AdminBundle\Publishing\Entity\Revision;
use AjroudSoftwares\AdminBundle\Resource\AdminResource;
use AjroudSoftwares\AdminBundle\Upload\RecordFiles;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;

/**
 * Adds a revision when the admin changed a record. What the record was before comes from its form (RecordChanges), so
 * a change made elsewhere since the last revision gets a revision of its own, and nobody is blamed for it.
 *
 * @internal
 */
final readonly class RevisionRecorder
{
    public const string CREATED = 'create';
    public const string UPDATED = 'update';
    /** Opened from a change that waited; the note is who proposed it. */
    public const string PROPOSED = 'proposed';
    /** The note is the date of the version that came back. */
    public const string RESTORED = 'restore';
    public const string IMPORTED = 'import';
    /** The note is the name of the custom action. */
    public const string ACTION = 'action';
    /** The note is "<transition>:<language>". */
    public const string TRANSITION = 'transition';
    /** The first version found, or a change made outside the admin. */
    public const string OUTSIDE = 'outside';
    /** By the app's code, with Revisions::record(). */
    public const string CODE = 'code';

    public function __construct(
        private CrudFormFactory $forms,
        private RecordChanges $changes,
        private Snapshots $snapshots,
        private RevisionStore $store,
        private ListQuery $lists,
        private TokenStorageInterface $tokens,
        private RecordFiles $files,
        private ?CurrentAgent $agent = null,
    ) {
    }

    /** Notes the values of a record that is about to change without its edit form. */
    public function remember(AdminResource $resource, object $record): void
    {
        if ($resource->config->getRevisions() !== null) {
            $this->forms->create($resource, $record, csrf: false);
        }
    }

    /**
     * After the change is flushed, in the same transaction when there is one.
     *
     * @param string|null $username who did it, when it is not the current user
     *
     * @return list<string> files of the revisions that are too old to be kept: to RecordFiles::deleteUnused(), once
     *                      the change is saved for good
     */
    public function record(AdminResource $resource, object $record, string $event, ?string $note = null, ?string $app = null, ?string $username = null): array
    {
        $rules = $resource->config->getRevisions();
        if ($rules === null) {
            return [];
        }
        $before = $event === self::CREATED ? null : $this->changes->snapshot($record);
        $after = $this->current($resource, $record);
        $id = $this->lists->identifierValue($resource, $record);
        $last = $this->store->latest($resource->name(), $id, 1)[0] ?? null;
        $outside = $before !== null && $last !== null ? Snapshots::difference($last->snapshot, $before) : [];
        $changed = Snapshots::difference($before ?? $last->snapshot ?? [], $after);
        if ($changed === [] && $last !== null && $event !== self::CREATED) {
            return [];
        }
        if ($before !== null && ($last === null || $outside !== [])) {
            $this->add($resource, $id, self::OUTSIDE, null, null, null, $outside, $before);
        }
        if ($changed !== [] || $before === null) {
            $agent = $this->agent?->grantId() !== null ? $this->agent->app() : null;
            $this->add($resource, $id, $event, $username ?? $this->tokens->getToken()?->getUserIdentifier(), $app ?? $agent, $note, $changed, $after);
        }

        return $this->store->prune($resource->name(), $id, $rules->keep);
    }

    /** The same outside a transaction: the old files are deleted at once. */
    public function recordNow(AdminResource $resource, object $record, string $event, ?string $note = null): void
    {
        $this->files->deleteUnused($this->record($resource, $record, $event, $note));
    }

    /** @return array<string, mixed> the values of a record now */
    public function current(AdminResource $resource, object $record): array
    {
        return $this->snapshots->of($resource, $record, $this->forms->create($resource, $record, csrf: false));
    }

    /**
     * @param list<string>         $changed
     * @param array<string, mixed> $snapshot
     */
    private function add(AdminResource $resource, string $id, string $event, ?string $username, ?string $app, ?string $note, array $changed, array $snapshot): void
    {
        $this->store->add(new Revision($resource->name(), $id, $event, $username, $app, $note, $changed, $snapshot, null), Snapshots::files($resource, $snapshot));
    }
}
