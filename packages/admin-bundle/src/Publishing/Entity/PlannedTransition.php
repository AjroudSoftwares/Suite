<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Publishing\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * A transition to make later. Written by Schedules, straight to the database.
 *
 * @internal
 */
#[ORM\Entity(readOnly: true)]
#[ORM\Table(name: 'admin_schedule')]
#[ORM\Index(name: 'admin_schedule_due', columns: ['state', 'due_at'])]
#[ORM\Index(name: 'admin_schedule_record', columns: ['admin', 'record'])]
class PlannedTransition
{
    public const string WAITING = 'waiting';
    /** Taken by a run; it stays so if the process dies in the middle. */
    public const string RUNNING = 'running';
    public const string FAILED = 'failed';
    /** The record was changed after it was planned, by someone who may not publish: "error" says who. */
    public const string CANCELLED = 'cancelled';
    /** Not a plan: an approval that ended for the same reason. "username" changed the record, "error" is their AI app. */
    public const string RETURNED = 'returned';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    protected ?int $id = null; // set by Doctrine

    public function __construct(
        #[ORM\Column(length: 64)]
        public readonly string $admin,
        #[ORM\Column(length: 64)]
        public readonly string $record,
        #[ORM\Column(length: 12)]
        public readonly string $locale,
        #[ORM\Column(length: 64)]
        public readonly string $transition,
        #[ORM\Column(name: 'due_at')]
        public readonly \DateTimeImmutable $dueAt,
        /** Who planned it, and had the right to. */
        #[ORM\Column(length: 180)]
        public readonly string $username,
        #[ORM\Column(length: 16)]
        public readonly string $state,
        /** Why it was not done. */
        #[ORM\Column(type: Types::TEXT, nullable: true)]
        public readonly ?string $error,
    ) {
    }

    public function getId(): ?int
    {
        return $this->id;
    }
}
