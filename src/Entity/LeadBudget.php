<?php

declare(strict_types=1);

namespace App\Entity;

use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/** Budget range a visitor gives in the contact or meeting form (optional), in euros. */
enum LeadBudget: string implements TranslatableInterface
{
    case Under2k = 'under_2k';
    case From2kTo10k = '2k_10k';
    case From10kTo30k = '10k_30k';
    case Over30k = 'over_30k';
    case Unknown = 'unknown';

    public function trans(TranslatorInterface $translator, ?string $locale = null): string
    {
        return $translator->trans('lead.budget.' . $this->value, locale: $locale);
    }
}
