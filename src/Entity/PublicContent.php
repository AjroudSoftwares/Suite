<?php

declare(strict_types=1);

namespace App\Entity;

/**
 * Marks an entity shown on the public pages: saving one empties the HTTP cache (HttpCachePurger), so the change is
 * visible at once. A module's public content entities implement it too.
 */
interface PublicContent
{
}
