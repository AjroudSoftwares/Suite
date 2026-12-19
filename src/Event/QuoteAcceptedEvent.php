<?php

declare(strict_types=1);

namespace App\Event;

use App\Entity\Quote;

/**
 * A client accepted a quote (dispatched by the module that offers acceptance, billing-pro, after saving it), so other
 * modules can follow up: create the invoice draft, notify, start a project. Nothing dispatches it in Community.
 */
final readonly class QuoteAcceptedEvent
{
    /** @param string $from where it was accepted ("depuis le lien", "depuis l'espace client") */
    public function __construct(
        public Quote $quote,
        public string $from,
    ) {
    }
}
