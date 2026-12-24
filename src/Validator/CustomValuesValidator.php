<?php

declare(strict_types=1);

namespace App\Validator;

use App\Service\CustomFields;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;

final class CustomValuesValidator extends ConstraintValidator
{
    public function __construct(private readonly CustomFields $fields)
    {
    }

    public function validate(mixed $value, Constraint $constraint): void
    {
        if (!$constraint instanceof CustomValues) {
            throw new UnexpectedTypeException($constraint, CustomValues::class);
        }
        $record = $this->context->getObject();
        $resource = $record === null ? null : CustomFields::resourceOf($record);
        if (!\is_array($value) || $resource === null) {
            return;
        }
        foreach ($this->fields->problems($resource, $value) as $problem) {
            $this->context->buildViolation($problem)->addViolation();
        }
    }
}
