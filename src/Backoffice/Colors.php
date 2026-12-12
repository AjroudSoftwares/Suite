<?php

declare(strict_types=1);

namespace App\Backoffice;

use App\Enum\ButtonType;

/** Bootstrap colour names stored by announcements (label) and buttons (type), with translated labels. */
final class Colors
{
    /**
     * Value => translation key (admin.color.<value>), for a choice field.
     *
     * @return array<string, string>
     */
    public static function choices(bool $buttonsOnly = false): array
    {
        $choices = [];
        foreach (ButtonType::cases() as $case) {
            if ($buttonsOnly || !\in_array($case, [ButtonType::OutlinePrimary, ButtonType::Link], true)) {
                $choices[$case->value] = 'admin.color.' . $case->value;
            }
        }

        return $choices;
    }
}
