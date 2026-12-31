<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/** An open stage of the sales pipeline (Paramètres → Deal stages). None saved: the usual four. Won and lost always follow. */
#[ORM\Entity]
#[ORM\Table(name: 'deal_stage')]
class DealStage
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    public function __construct(
        /** Kept on the deals (Deal::$stage): never changes, even when renamed. */
        #[ORM\Column(length: 20, unique: true)]
        private string $code,
        /** Empty on a stage of the usual list: its translated name. */
        #[ORM\Column(length: 60, nullable: true)]
        private ?string $label,
        /** Usual chance of winning at this stage, in percent. */
        #[ORM\Column]
        private int $probability,
        #[ORM\Column]
        private int $position,
    ) {
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getCode(): string
    {
        return $this->code;
    }

    public function getLabel(): ?string
    {
        return $this->label;
    }

    public function getProbability(): int
    {
        return $this->probability;
    }

    public function getPosition(): int
    {
        return $this->position;
    }

    public function update(?string $label, int $probability, int $position): void
    {
        [$this->label, $this->probability, $this->position] = [$label, $probability, $position];
    }
}
