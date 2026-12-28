<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Mcp;

/** What connected AI apps may do with one subject (an admin, by default), chosen on the "AI apps" page. */
enum AccessLevel: string
{
    case None = 'none';
    case Read = 'read';
    /** Create and change what is not public; a change that would be public waits for a person. */
    case Draft = 'draft';
    /** Create and change at once, as the person who approved the app. */
    case Write = 'write';

    public function includes(self $needed): bool
    {
        return $this->rank() >= $needed->rank();
    }

    private function rank(): int
    {
        return (int) array_search($this, self::cases(), true);
    }
}
