<?php

declare(strict_types=1);

namespace App\Entity;

/** A record whose amounts have their own currency; without one, it gets the main currency (App\Accounting\MainCurrency). */
interface HasCurrency
{
    /** Sets the currency when none was chosen. */
    public function defaultCurrency(string $currency): void;
}
