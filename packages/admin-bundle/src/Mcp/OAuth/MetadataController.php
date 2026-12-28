<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Mcp\OAuth;

use AjroudSoftwares\AdminBundle\Mcp\McpRouteLoader;
use AjroudSoftwares\AdminBundle\Mcp\McpUrls;
use Symfony\Component\HttpFoundation\JsonResponse;

/**
 * The documents an app reads before logging in: protected resource metadata (RFC 9728) and authorization server
 * metadata (RFC 8414). The site is its own authorization server. Public, without session.
 *
 * @internal
 */
final readonly class MetadataController
{
    public function __construct(private McpUrls $urls, private ClientDocument $documents)
    {
    }

    public function resource(): JsonResponse
    {
        return self::json([
            'resource' => $this->urls->endpoint(),
            'authorization_servers' => [$this->urls->issuer()],
            'bearer_methods_supported' => ['header'],
            'scopes_supported' => ['mcp'],
        ]);
    }

    public function server(): JsonResponse
    {
        $methods = ['none', 'client_secret_post', 'client_secret_basic'];

        return self::json([
            'issuer' => $this->urls->issuer(),
            'authorization_endpoint' => $this->urls->of(McpRouteLoader::AUTHORIZE),
            'token_endpoint' => $this->urls->of(McpRouteLoader::TOKEN),
            'registration_endpoint' => $this->urls->of(McpRouteLoader::REGISTER),
            'revocation_endpoint' => $this->urls->of(McpRouteLoader::REVOKE),
            'response_types_supported' => ['code'],
            'grant_types_supported' => ['authorization_code', 'refresh_token'],
            'code_challenge_methods_supported' => ['S256'],
            'token_endpoint_auth_methods_supported' => $methods,
            'revocation_endpoint_auth_methods_supported' => $methods,
            'scopes_supported' => ['mcp'],
            'authorization_response_iss_parameter_supported' => true,
            'client_id_metadata_document_supported' => $this->documents->isSupported(),
        ]);
    }

    /** @param array<string, mixed> $data */
    private static function json(array $data): JsonResponse
    {
        return new JsonResponse($data, headers: ['Access-Control-Allow-Origin' => '*', 'Cache-Control' => 'public, max-age=3600']);
    }
}
