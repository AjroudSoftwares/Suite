<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Publishing;

use AjroudSoftwares\AdminBundle\Resource\AdminResource;
use Symfony\Component\Workflow\Marking;
use Symfony\Component\Workflow\MarkingStore\MarkingStoreInterface;

/**
 * The state of a record in one language, as Symfony Workflow reads and writes it.
 *
 * @internal
 */
final readonly class RecordMarkingStore implements MarkingStoreInterface
{
    public function __construct(private RecordStates $states, private AdminResource $resource, private string $locale)
    {
    }

    public function getMarking(object $subject): Marking
    {
        return new Marking([$this->states->place($this->resource, $subject, $this->locale) => 1]);
    }

    /** @param array<string, mixed> $context */
    public function setMarking(object $subject, Marking $marking, array $context = []): void
    {
        $this->states->set($this->resource, $subject, $this->locale, (string) array_key_first($marking->getPlaces()));
    }
}
