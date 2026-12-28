<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Publishing\Entity;

use Doctrine\ORM\Mapping as ORM;

/**
 * State of a record in a language other than the main one, whose state is in the record's own column. No row: a draft.
 * Written by RecordStates, straight to the database.
 *
 * @internal
 */
#[ORM\Entity(readOnly: true)]
#[ORM\Table(name: 'admin_language_state')]
#[ORM\UniqueConstraint(name: 'admin_language_state_record', columns: ['entity', 'record', 'locale'])]
class LanguageState
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    protected ?int $id = null; // set by Doctrine

    public function __construct(
        /** Root class of the record. */
        #[ORM\Column(length: 190)]
        public readonly string $entity,
        #[ORM\Column(length: 64)]
        public readonly string $record,
        #[ORM\Column(length: 12)]
        public readonly string $locale,
        #[ORM\Column(length: 64)]
        public readonly string $place,
    ) {
    }

    public function getId(): ?int
    {
        return $this->id;
    }
}
