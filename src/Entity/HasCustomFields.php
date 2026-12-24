<?php

declare(strict_types=1);

namespace App\Entity;

use App\Validator\CustomValues;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Values of the custom fields (CustomField) of a record, by field name: strings, numbers, booleans, dates as
 * YYYY-MM-DD. Empty values are not kept. Checked against the definitions by CustomValues.
 */
trait HasCustomFields
{
    /** @var array<string, scalar>|null */
    #[ORM\Column(type: Types::JSON, nullable: true)]
    #[CustomValues]
    private ?array $customFields = null;

    /** @return array<string, scalar> */
    public function getCustomFields(): array
    {
        return $this->customFields ?? [];
    }

    /**
     * Replaces every value: a field left out, null or empty is cleared.
     *
     * @param array<string, scalar|null>|null $values
     */
    public function setCustomFields(?array $values): static
    {
        $values = array_filter($values ?? [], static fn (mixed $value): bool => $value !== null && $value !== '');
        ksort($values);
        $this->customFields = $values === [] ? null : $values;

        return $this;
    }
}
