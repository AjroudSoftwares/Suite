<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Mcp;

use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Absolute addresses of the MCP server and of its OAuth server.
 *
 * @internal
 */
final readonly class McpUrls
{
    public function __construct(private UrlGeneratorInterface $urls, private McpSettings $settings)
    {
    }

    /** The address people give to their AI app; tokens are issued for it. */
    public function endpoint(): string
    {
        return $this->of(McpRouteLoader::ENDPOINT);
    }

    /** Where a client without a valid token learns how to log in (RFC 9728). */
    public function resourceMetadata(): string
    {
        return $this->of(McpRouteLoader::PROTECTED_RESOURCE, ['suffix' => $this->settings->path]);
    }

    /** The site's origin, for example https://example.com: the issuer of the OAuth server. */
    public function issuer(): string
    {
        return (string) preg_replace('#^(https?://[^/]+).*$#', '$1', $this->of(McpRouteLoader::SERVER_METADATA));
    }

    /** Whether an OAuth "resource" parameter names this server. */
    public function isEndpoint(string $resource): bool
    {
        return rtrim($resource, '/') === rtrim($this->endpoint(), '/');
    }

    /** @param array<string, string> $parameters */
    public function of(string $route, array $parameters = []): string
    {
        return $this->urls->generate($route, $parameters, UrlGeneratorInterface::ABSOLUTE_URL);
    }
}
