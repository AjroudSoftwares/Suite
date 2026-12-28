<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Comment;

use AjroudSoftwares\AdminBundle\Comment\Entity\Comment;

/**
 * What comments/_card.html.twig shows.
 *
 * @internal
 */
final readonly class CommentsView
{
    /**
     * @param list<Thread>          $threads
     * @param array<string, string> $fields  label by input
     */
    public function __construct(public array $threads, public array $fields, private Comments $comments)
    {
    }

    public function mayDelete(Comment $comment): bool
    {
        return $this->comments->mayDelete($comment);
    }
}
