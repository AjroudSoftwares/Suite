<?php

declare(strict_types=1);

namespace App\Backoffice;

use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Language of an email sent from an admin action (Send, Invite): the "locale" chosen on its confirmation
 * (templates/backoffice/_email_action.html.twig), French by default.
 */
final readonly class EmailLocale
{
    public const array LOCALES = ['fr', 'en', 'ar'];

    public function __construct(private RequestStack $requests)
    {
    }

    public function chosen(): string
    {
        $locale = $this->requests->getCurrentRequest()?->request->getString('locale');

        return \in_array($locale, self::LOCALES, true) ? $locale : 'fr';
    }
}
