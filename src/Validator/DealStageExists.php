<?php

declare(strict_types=1);

namespace App\Validator;

use Symfony\Component\Validator\Constraint;

/** The stage of a deal is one of this install's (App\Service\Crm\DealStages). */
#[\Attribute(\Attribute::TARGET_PROPERTY)]
final class DealStageExists extends Constraint
{
}
