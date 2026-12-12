<?php

declare(strict_types=1);

namespace App\Api;

/**
 * Writing through the data API (POST, PATCH) is an Enterprise feature (docs/10-editions-plan.md §2): the Community
 * edition's API is read-only. A module unlocks writes by providing this service (#[AsAlias(ContentApiWrites::class)]);
 * ContentApiController receives it as an optional dependency.
 */
interface ContentApiWrites
{
    /** Who unlocks writes, for the API index (e.g. "Enterprise module mcp"). */
    public function providedBy(): string;
}
