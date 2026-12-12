<?php

declare(strict_types=1);

namespace App\Event;

use App\Entity\AbstractQuote;

/**
 * Dispatched when a client opens a quote or an invoice (emailed signed link, client space), before rendering
 * templates/admin/documents/document.html.twig. Modules add actions to the page: the billing-pro module sets the
 * "Accept the quote" URL. Nothing listens in the Community edition, so the page is read-only.
 */
final class DocumentPageEvent
{
    public const string VIA_LINK = 'link';
    public const string VIA_PORTAL = 'portal';

    private ?string $acceptUrl = null;

    /**
     * @param string $returnUrl where to come back after an action (the page itself)
     * @param string $via       self::VIA_LINK or self::VIA_PORTAL
     */
    public function __construct(
        public readonly AbstractQuote $document,
        public readonly string $locale,
        public readonly string $returnUrl,
        public readonly string $via,
    ) {
    }

    public function setAcceptUrl(?string $url): void
    {
        $this->acceptUrl = $url;
    }

    public function acceptUrl(): ?string
    {
        return $this->acceptUrl;
    }
}
