<?php

declare(strict_types=1);

namespace App\Entity;

use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/** When the visitor wants the project to start (optional field of the contact and meeting forms). */
enum LeadTimeline: string implements TranslatableInterface
{
    case Asap = 'asap';
    case Within3Months = '3_months';
    case Within6Months = '6_months';
    case Flexible = 'flexible';

    public function trans(TranslatorInterface $translator, ?string $locale = null): string
    {
        return $translator->trans('lead.timeline.' . $this->value, locale: $locale);
    }
}
