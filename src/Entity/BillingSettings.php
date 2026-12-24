<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/** Paramètres → Billing (one row): the main currency (read through App\Accounting\MainCurrency), the stamp duty added to each new invoice in one currency (0 = none), and how long new quotes stand. */
#[ORM\Entity]
#[ORM\Table(name: 'billing_settings')]
class BillingSettings
{
    public const int DEFAULT_QUOTE_VALIDITY = 30;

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

    /** How many days a new quote stands (Quote::$validUntil); 0 = no validity date. */
    #[ORM\Column(options: ['default' => self::DEFAULT_QUOTE_VALIDITY])]
    private int $quoteValidityDays = self::DEFAULT_QUOTE_VALIDITY;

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

    public function getQuoteValidityDays(): int
    {
        return $this->quoteValidityDays;
    }

    public function setQuoteValidityDays(int $days): static
    {
        $this->quoteValidityDays = max(0, min(365, $days));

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
