<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Moderation;

use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Where a public comment stands. Only approved ones belong on the site.
 */
enum ModerationStatus: string implements TranslatableInterface
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Spam = 'spam';

    public function trans(TranslatorInterface $translator, ?string $locale = null): string
    {
        return $translator->trans('moderation.status.' . $this->value, [], 'AjroudAdmin', $locale);
    }
}
