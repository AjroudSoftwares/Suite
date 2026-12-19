<?php

declare(strict_types=1);

namespace App\Event;

use App\Entity\Contact;
use App\Entity\Meeting;

/**
 * A visitor's contact or meeting request was saved (ContactRequestHandler), after the owners' notification and before
 * the emails. Modules react to new leads: notify elsewhere, enrich, hand it to an agent. Listeners run during the
 * visitor's request: keep them quick, or dispatch a Messenger message.
 */
final readonly class ContactReceivedEvent
{
    public function __construct(public Contact $contact)
    {
    }

    public function isMeeting(): bool
    {
        return $this->contact instanceof Meeting;
    }
}
