<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Moderation;

/**
 * An entity visitors create and the team lets through: a comment, a review, a question. Its admin extends
 * ModerationAdmin. New ones start as Pending. See docs/how-to/moderate-comments.md.
 */
interface Moderated
{
    public function getModerationStatus(): ModerationStatus;

    public function moderate(ModerationStatus $status): void;
}
