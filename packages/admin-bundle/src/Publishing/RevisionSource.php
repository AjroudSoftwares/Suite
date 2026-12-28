<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Publishing;

use AjroudSoftwares\AdminBundle\Change\Entity\HeldChange;
use AjroudSoftwares\AdminBundle\Publishing\Entity\Revision;

/**
 * Where a saved form came from, when it is not a plain edit.
 *
 * @internal
 */
final readonly class RevisionSource
{
    private function __construct(public string $event, public ?string $note, public ?string $app = null)
    {
    }

    public static function of(?HeldChange $change, ?Revision $restored): ?self
    {
        return match (true) {
            $restored !== null => new self(RevisionRecorder::RESTORED, $restored->createdAt->format('Y-m-d H:i')),
            $change !== null => new self(RevisionRecorder::PROPOSED, $change->username, $change->app),
            default => null,
        };
    }
}
