<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Comment;

use AjroudSoftwares\AdminBundle\Comment\Entity\Comment;

/**
 * A remark and its answers.
 *
 * @internal
 */
final readonly class Thread
{
    /**
     * @param string|null   $label   of the field, null for the whole record
     * @param list<Comment> $answers
     */
    public function __construct(public Comment $comment, public ?string $label, public array $answers)
    {
    }
}
