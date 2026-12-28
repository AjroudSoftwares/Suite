<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Mcp\Server;

/**
 * A JSON-RPC error: the message itself is wrong, not what a tool did.
 *
 * @internal
 */
final class ProtocolError extends \RuntimeException
{
    public const int INVALID_REQUEST = -32600;
    public const int METHOD_NOT_FOUND = -32601;
    public const int INVALID_PARAMS = -32602;
    public const int INTERNAL_ERROR = -32603;
    /** Before the version of 2026-07-28. */
    public const int RESOURCE_NOT_FOUND = -32002;
    public const int PARSE_ERROR = -32700;
    public const int HEADER_MISMATCH = -32020;
    public const int UNSUPPORTED_VERSION = -32022;

    /** @param array<string, mixed>|null $data */
    public function __construct(int $code, string $message, public readonly int $status = 200, public readonly ?array $data = null)
    {
        parent::__construct($message, $code);
    }
}
