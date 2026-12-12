<?php

declare(strict_types=1);

namespace App\Module;

/** Ajroud Suite editions (docs/10-editions-plan.md): what a module needs, and what an install runs. */
enum Edition: string
{
    case Community = 'community';
    case Enterprise = 'enterprise';
}
