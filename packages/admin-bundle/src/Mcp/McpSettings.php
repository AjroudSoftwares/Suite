<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Mcp;

/**
 * The ajroud_admin.mcp configuration. The service exists only when the module is enabled.
 *
 * @internal
 */
final readonly class McpSettings
{
    /**
     * @param list<string> $allowedOrigins
     * @param list<string> $redirectSchemes
     */
    public function __construct(
        public string $path,
        public string $page,
        public string $name,
        public string $instructions,
        public bool $oauthOnly,
        public int $rateLimit,
        public int $maxBody,
        public array $allowedOrigins,
        public array $redirectSchemes,
    ) {
    }
}
