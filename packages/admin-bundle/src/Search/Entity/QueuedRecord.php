<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Search\Entity;

use Doctrine\ORM\Mapping as ORM;

/**
 * A record whose texts the search engine must get again. Written by SearchQueue in the transaction that changes the
 * record, so that nothing is forgotten while the engine is down. A record may be there several times.
 *
 * @internal
 */
#[ORM\Entity(readOnly: true)]
#[ORM\Table(name: 'admin_search_queue')]
class QueuedRecord
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    protected ?int $id = null; // set by Doctrine

    public function __construct(
        #[ORM\Column(length: 64)]
        public readonly string $admin,
        #[ORM\Column(length: 64)]
        public readonly string $record,
    ) {
    }

    public function getId(): ?int
    {
        return $this->id;
    }
}
