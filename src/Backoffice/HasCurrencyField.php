<?php

declare(strict_types=1);

namespace App\Backoffice;

use AjroudSoftwares\AdminBundle\Field\Field;
use AjroudSoftwares\AdminBundle\Field\Fields;
use App\Accounting\MainCurrency;
use App\Entity\HasCurrency;
use Symfony\Contracts\Service\Attribute\Required;

/** Admins of records with their own currency: chosen in a menu, and new ones start with the main currency. */
trait HasCurrencyField
{
    private MainCurrency $mainCurrency;

    #[Required]
    public function setMainCurrency(MainCurrency $mainCurrency): void
    {
        $this->mainCurrency = $mainCurrency;
    }

    public function createEntity(string $class): object
    {
        $record = parent::createEntity($class);
        if ($record instanceof HasCurrency) {
            $this->mainCurrency->applyTo($record);
        }

        return $record;
    }

    private function currencyField(Fields $fields, string $name): Field
    {
        return $fields->choice($name, $this->mainCurrency->choices());
    }
}
