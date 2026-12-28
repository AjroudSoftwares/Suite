<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Mcp\Server;

use AjroudSoftwares\AdminBundle\Mcp\CurrentAgent;
use AjroudSoftwares\AdminBundle\Mcp\McpAuthenticator;
use AjroudSoftwares\AdminBundle\Mcp\McpSettings;
use AjroudSoftwares\AdminBundle\Mcp\McpUrls;
use AjroudSoftwares\AdminBundle\Mcp\RequestLimiter;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The MCP endpoint (Streamable HTTP without streaming): one JSON-RPC message per POST, one JSON answer.
 *
 * @internal
 */
final readonly class McpController
{
    public function __construct(
        private Protocol $protocol,
        private McpSettings $settings,
        private McpUrls $urls,
        private CurrentAgent $agent,
        private McpAuthenticator $authenticator,
        private RequestLimiter $limiter,
    ) {
    }

    public function __invoke(Request $request): Response
    {
        $origin = $request->headers->get('Origin');
        if ($origin !== null && $origin !== $this->urls->issuer() && !\in_array($origin, $this->settings->allowedOrigins, true)) {
            return self::error(null, new ProtocolError(ProtocolError::INVALID_REQUEST, 'This Origin is not allowed.', Response::HTTP_FORBIDDEN));
        }
        // The firewall answers first; this covers an app that forgot to declare it.
        $grant = $this->agent->grantId();
        if ($grant === null && ($this->settings->oauthOnly || $this->agent->username() === '')) {
            return $this->authenticator->start($request);
        }
        if (!$request->isMethod('POST')) {
            return new Response(null, Response::HTTP_METHOD_NOT_ALLOWED, ['Allow' => 'POST']);
        }
        $this->limiter->check($request, $this->settings->maxBody, $grant !== null ? 'grant-' . $grant : null);
        $message = json_decode($request->getContent(), true, 128);
        $id = \is_array($message) && (\is_string($message['id'] ?? null) || \is_int($message['id'] ?? null)) ? $message['id'] : null;
        try {
            if (!\is_array($message)) {
                throw new ProtocolError(ProtocolError::PARSE_ERROR, 'Parse error: expected one JSON-RPC 2.0 message.', Response::HTTP_BAD_REQUEST);
            }
            $result = $this->protocol->answer($request, $message);
        } catch (ProtocolError $e) {
            return self::error($id, $e);
        }

        return $result === null ? new Response(null, Response::HTTP_ACCEPTED) : self::json(['jsonrpc' => '2.0', 'id' => $id, 'result' => $result === [] ? new \stdClass() : $result]);
    }

    private static function error(string|int|null $id, ProtocolError $e): JsonResponse
    {
        return self::json(['jsonrpc' => '2.0', 'id' => $id, 'error' => ['code' => $e->getCode(), 'message' => $e->getMessage()] + ($e->data !== null ? ['data' => $e->data] : [])], $e->status);
    }

    /** @param array<string, mixed> $data */
    private static function json(array $data, int $status = Response::HTTP_OK): JsonResponse
    {
        $response = new JsonResponse(null, $status, ['Cache-Control' => 'no-store']);
        $response->setEncodingOptions(\JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES | \JSON_INVALID_UTF8_SUBSTITUTE);

        return $response->setData($data);
    }
}
