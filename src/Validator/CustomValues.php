<?php

declare(strict_types=1);

namespace App\Validator;

use Symfony\Component\Validator\Constraint;

/** The custom field values of a record (HasCustomFields) match their definitions (CustomFields::problems()). */
#[\Attribute(\Attribute::TARGET_PROPERTY)]
final class CustomValues extends Constraint
{
}
