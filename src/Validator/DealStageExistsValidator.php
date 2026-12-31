<?php

declare(strict_types=1);

namespace App\Validator;

use App\Service\Crm\DealStages;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;

final class DealStageExistsValidator extends ConstraintValidator
{
    public function __construct(private readonly DealStages $stages)
    {
    }

    public function validate(mixed $value, Constraint $constraint): void
    {
        if (!$constraint instanceof DealStageExists) {
            throw new UnexpectedTypeException($constraint, DealStageExists::class);
        }
        if (!\in_array($value, $this->stages->codes(), true)) {
            $this->context->buildViolation('The value you selected is not a valid choice.')->addViolation();
        }
    }
}
