<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/** Paramètres → Billing (one row): the main currency (read through App\Accounting\MainCurrency), and the stamp duty added to each new invoice in one currency; 0 = none. */
#[ORM\Entity]
#[ORM\Table(name: 'billing_settings')]
class BillingSettings
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(options: ['default' => 0])]
    private float $stampDuty = 0;

    #[ORM\Column(length: 3, options: ['default' => 'TND'])]
    private string $stampCurrency = 'TND';

    #[ORM\Column(length: 3, options: ['default' => 'TND'])]
    private string $currency = 'TND';

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getCurrency(): string
    {
        return $this->currency;
    }

    public function setCurrency(string $currency): static
    {
        $this->currency = strtoupper($currency);

        return $this;
    }

    public function getStampDuty(): float
    {
        return $this->stampDuty;
    }

    public function getStampCurrency(): string
    {
        return $this->stampCurrency;
    }

    public function setStamp(float $duty, string $currency): static
    {
        $this->stampDuty = max(0, $duty);
        $this->stampCurrency = strtoupper($currency);

        return $this;
    }
}
