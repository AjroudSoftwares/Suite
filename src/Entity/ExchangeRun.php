<?php

declare(strict_types=1);

namespace App\Entity;

use AjroudSoftwares\AdminBundle\Import\ImportRun;
use Doctrine\ORM\Mapping as ORM;

/**
 * One import (later export) as kept in the history: the bundle's ImportRun as stored, with what it changed so that
 * it can be undone. Read and written only by App\Exchange\DoctrineExchangeStore.
 */
#[ORM\Entity]
#[ORM\Table(name: 'exchange_run')]
#[ORM\Index(name: 'idx_exchange_run_resource', columns: ['resource', 'created_at'])]
class ExchangeRun
{
    #[ORM\Column(type: 'datetime_immutable', nullable: true)]
    private ?\DateTimeImmutable $undoneAt = null;

    /**
     * @param array<string, int> $counts
     * @param list<mixed>        $changes
     */
    public function __construct(
        #[ORM\Id]
        #[ORM\Column(length: 32)]
        private string $id,
        #[ORM\Column(length: 60)]
        private string $resource,
        #[ORM\Column(length: 255)]
        private string $file,
        #[ORM\Column(length: 120, nullable: true)]
        private ?string $profile,
        #[ORM\Column(name: 'user_name', length: 180, nullable: true)]
        private ?string $user,
        #[ORM\Column(type: 'datetime_immutable')]
        private \DateTimeImmutable $createdAt,
        #[ORM\Column(type: 'json')]
        private array $counts,
        #[ORM\Column(type: 'json')]
        private array $changes,
        #[ORM\Column(length: 10, options: ['default' => 'import'])]
        private string $kind = 'import',
    ) {
    }

    public static function fromRun(ImportRun $run): self
    {
        $record = new self($run->id, $run->admin, mb_substr($run->file, 0, 255), $run->profile, $run->user, $run->at, $run->counts, $run->changes);
        $record->undoneAt = $run->undoneAt;

        return $record;
    }

    public function toRun(): ImportRun
    {
        return ImportRun::fromArray([
            'id' => $this->id, 'admin' => $this->resource, 'file' => $this->file, 'profile' => $this->profile, 'user' => $this->user,
            'at' => $this->createdAt->format(\DATE_ATOM), 'counts' => $this->counts, 'changes' => $this->changes,
            'undoneAt' => $this->undoneAt?->format(\DATE_ATOM),
        ]);
    }

    public function getId(): string
    {
        return $this->id;
    }

    public function getKind(): string
    {
        return $this->kind;
    }

    public function markUndone(?\DateTimeImmutable $at): void
    {
        $this->undoneAt = $at;
    }
}
