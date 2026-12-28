<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Publishing;

use AjroudSoftwares\AdminBundle\Resource\ResourceRegistry;

/**
 * For your own code that changes records: adds the change to their history. The admin's forms, imports, actions and AI
 * apps do it themselves. See docs/how-to/keep-revisions.md.
 */
final readonly class Revisions
{
    public function __construct(
        private ResourceRegistry $registry,
        private RevisionRecorder $recorder,
    ) {
    }

    /**
     * Call it after $manager->flush(). Nothing is added when the record is the same as in its last revision.
     *
     * @param string|null $note shown in the history, for example "Nightly import"
     */
    public function record(object $record, ?string $note = null): void
    {
        $found = false;
        foreach ($this->registry->namesFor($record::class) as $name) {
            $resource = $this->registry->get($name);
            if ($resource->config->getRevisions() !== null) {
                $found = true;
                $this->recorder->recordNow($resource, $record, RevisionRecorder::CODE, $note);
            }
        }
        if (!$found) {
            throw new \LogicException(\sprintf('No admin of %s calls $config->revisions().', $record::class));
        }
    }
}
