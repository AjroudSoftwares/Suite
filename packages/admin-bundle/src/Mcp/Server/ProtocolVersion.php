<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Mcp\Server;

use Symfony\Component\HttpFoundation\Request;

/**
 * The versions of the Model Context Protocol this server speaks. From 2026-07-28 each request stands alone: it says
 * its version in its metadata and repeats it, its method and its target in headers. Before, "initialize" opened the
 * conversation.
 *
 * @internal
 */
final class ProtocolVersion
{
    public const string MODERN = '2026-07-28';
    public const array LEGACY = ['2025-11-25', '2025-06-18', '2025-03-26'];
    private const string META_VERSION = 'io.modelcontextprotocol/protocolVersion';
    private const string META_CAPABILITIES = 'io.modelcontextprotocol/clientCapabilities';

    /**
     * Whether the message uses the version of 2026-07-28; checks what this version requires.
     *
     * @param array<mixed> $params
     *
     * @throws ProtocolError
     */
    public static function isModern(Request $request, string $method, array $params): bool
    {
        $header = $request->headers->get('MCP-Protocol-Version');
        $meta = \is_array($params['_meta'] ?? null) ? $params['_meta'] : [];
        $version = $meta[self::META_VERSION] ?? null;
        if ($version === null && $method !== 'server/discover' && ($header === null || \in_array($header, self::LEGACY, true) || $method === 'initialize')) {
            return false;
        }
        if ($version === null && $header !== null && $header !== self::MODERN) {
            throw self::unsupported($header);
        }
        if (!\is_string($version) || !\is_array($meta[self::META_CAPABILITIES] ?? null)) {
            throw new ProtocolError(ProtocolError::INVALID_PARAMS, \sprintf('params._meta must hold "%s" (a string) and "%s" (an object).', self::META_VERSION, self::META_CAPABILITIES), 400);
        }
        if ($version !== self::MODERN) {
            throw self::unsupported($version);
        }
        self::assertHeader($request, 'MCP-Protocol-Version', $version);
        self::assertHeader($request, 'Mcp-Method', $method);
        if (\in_array($method, ['tools/call', 'prompts/get'], true)) {
            self::assertHeader($request, 'Mcp-Name', \is_string($params['name'] ?? null) ? $params['name'] : '');
        }

        if ($method === 'resources/read') {
            self::assertHeader($request, 'Mcp-Name', \is_string($params['uri'] ?? null) ? $params['uri'] : '');
        }

        return true;
    }

    /** The version answered to "initialize": the one asked for, else the newest that has this method. */
    public static function negotiate(mixed $asked): string
    {
        return \is_string($asked) && \in_array($asked, self::LEGACY, true) ? $asked : self::LEGACY[0];
    }

    private static function assertHeader(Request $request, string $name, string $expected): void
    {
        $value = $request->headers->get($name);
        if ($value !== null && preg_match('/^=\?base64\?(.*)\?=$/D', $value, $match) === 1) {
            $value = base64_decode($match[1], true);
        }
        if ($value !== $expected) {
            throw new ProtocolError(ProtocolError::HEADER_MISMATCH, \sprintf('The %s header is missing or does not match the message.', $name), 400);
        }
    }

    private static function unsupported(string $version): ProtocolError
    {
        return new ProtocolError(ProtocolError::UNSUPPORTED_VERSION, 'Unsupported protocol version.', 400, ['supported' => [self::MODERN, ...self::LEGACY], 'requested' => $version]);
    }
}
