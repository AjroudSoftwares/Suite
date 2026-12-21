<?php

declare(strict_types=1);

namespace App\Backoffice;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Language of an email sent from an admin action (Send, Invite): the "locale" chosen on its confirmation
 * (templates/backoffice/_email_action.html.twig, which proposes the client's language, or the admin's).
 */
final readonly class EmailLocale
{
    /** @param list<string> $locales */
    public function __construct(
        private RequestStack $requests,
        #[Autowire('%kernel.enabled_locales%')]
        private array $locales,
    ) {
    }

    /** @return array<string, string> code => its own name (Français, Deutsch…) */
    public function choices(): array
    {
        return array_combine($this->locales, array_map(static fn (string $locale): string => mb_convert_case((string) \Locale::getDisplayLanguage($locale, $locale), \MB_CASE_TITLE), $this->locales));
    }

    public function chosen(): string
    {
        $request = $this->requests->getCurrentRequest();
        $locale = $request?->request->getString('locale');

        return \in_array($locale, $this->locales, true) ? $locale : $request?->getLocale() ?? 'fr';
    }
}
