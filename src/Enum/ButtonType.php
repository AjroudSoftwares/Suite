<?php

declare(strict_types=1);

namespace App\Enum;

/** Bootstrap button styles an announcement may use. */
enum ButtonType: string
{
    case Primary = 'primary';
    case Secondary = 'secondary';
    case Success = 'success';
    case Danger = 'danger';
    case Warning = 'warning';
    case Info = 'info';
    case Light = 'light';
    case Dark = 'dark';
    case OutlinePrimary = 'outline-primary';
    case Link = 'link';

    /** @return array<string, string> label => value, for choice fields */
    public static function choices(): array
    {
        return array_column(self::cases(), 'value', 'name');
    }
}
