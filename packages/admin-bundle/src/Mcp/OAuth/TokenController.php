<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Mcp\OAuth;

use AjroudSoftwares\AdminBundle\Mcp\Entity\AgentClient;
use AjroudSoftwares\AdminBundle\Mcp\Entity\AgentGrant;
use AjroudSoftwares\AdminBundle\Mcp\McpSettings;
use AjroudSoftwares\AdminBundle\Mcp\McpUrls;
use AjroudSoftwares\AdminBundle\Mcp\RequestLimiter;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * What apps call without a browser: registration (RFC 7591), tokens, revocation (RFC 7009).
 *
 * @internal
 */
final readonly class TokenController
{
    public function __construct(
        private Clients $clients,
        private Grants $grants,
        private McpSettings $settings,
        private McpUrls $urls,
        private RequestLimiter $limiter,
        private LoggerInterface $logger,
    ) {
    }

    public function register(Request $request): JsonResponse
    {
        $this->limiter->check($request);
        $data = json_decode($request->getContent(), true);
        if (!\is_array($data)) {
            return self::error('invalid_client_metadata', 'Expected a JSON object.');
        }
        $uris = RedirectUris::validate($data['redirect_uris'] ?? null, $this->settings->redirectSchemes);
        if ($uris === null) {
            return self::error('invalid_redirect_uri', 'redirect_uris: 1 to 10 https URLs (http only for localhost), without fragment.');
        }
        $method = $data['token_endpoint_auth_method'] ?? 'client_secret_basic';
        if (!\in_array($method, ['none', 'client_secret_post', 'client_secret_basic'], true)) {
            return self::error('invalid_client_metadata', 'token_endpoint_auth_method: none, client_secret_post or client_secret_basic.');
        }
        $name = trim(\is_string($data['client_name'] ?? null) ? $data['client_name'] : '');
        $secret = $method === 'none' ? null : bin2hex(random_bytes(32));
        $client = $this->clients->register(mb_substr($name !== '' ? $name : 'AI app', 0, 100), $uris, $secret);
        $this->logger->info('AI apps: "{name}" registered.', ['name' => $client->getName()]);

        return self::json([
            'client_id' => $client->getClientId(),
            'client_id_issued_at' => time(),
            'client_name' => $client->getName(),
            'redirect_uris' => $uris,
            'grant_types' => ['authorization_code', 'refresh_token'],
            'response_types' => ['code'],
            'token_endpoint_auth_method' => $method,
        ] + ($secret !== null ? ['client_secret' => $secret, 'client_secret_expires_at' => 0] : []), Response::HTTP_CREATED);
    }

    public function token(Request $request): JsonResponse
    {
        $this->limiter->check($request);
        $params = $request->request;
        $client = $this->client($request);
        if ($client === null) {
            return self::error('invalid_client', 'Unknown client or wrong secret.', Response::HTTP_UNAUTHORIZED);
        }
        $resource = $params->getString('resource');
        if ($resource !== '' && !$this->urls->isEndpoint($resource)) {
            return self::error('invalid_target', \sprintf('This server issues tokens for %s only.', $this->urls->endpoint()));
        }
        $grant = $params->getString('grant_type');
        if (!\in_array($grant, ['authorization_code', 'refresh_token'], true)) {
            return self::error('unsupported_grant_type', 'authorization_code or refresh_token.');
        }
        $tokens = $grant === 'refresh_token'
            ? $this->grants->refresh($client, $params->getString('refresh_token'))
            : $this->grants->exchangeCode($client, $params->getString('code'), $params->getString('redirect_uri'), $params->getString('code_verifier'));
        if ($tokens === null) {
            return self::error('invalid_grant', $grant === 'refresh_token' ? 'Invalid, expired or already used refresh token.' : 'Invalid, expired or already used code, or wrong redirect_uri or code_verifier.');
        }

        return self::json([
            'access_token' => $tokens['access'],
            'token_type' => 'Bearer',
            'expires_in' => AgentGrant::ACCESS_LIFETIME,
            'refresh_token' => $tokens['refresh'],
            'scope' => 'mcp',
        ]);
    }

    public function revoke(Request $request): JsonResponse
    {
        $this->limiter->check($request);
        $client = $this->client($request);
        if ($client !== null) {
            $this->grants->revoke($client, $request->request->getString('token'));
        }

        return self::json([]); // RFC 7009: 200 whatever the token
    }

    /** client_id (+ client_secret) in the body, or HTTP Basic. Public clients send no secret. */
    private function client(Request $request): ?AgentClient
    {
        $user = $request->getUser();
        $id = $user !== null ? urldecode($user) : $request->request->getString('client_id');
        $secret = $user !== null ? urldecode((string) $request->getPassword()) : $request->request->getString('client_secret');
        $client = $this->clients->find($id);

        return $client !== null && ($client->isPublic() || $client->checkSecret($secret)) ? $client : null;
    }

    private static function error(string $error, string $description, int $status = Response::HTTP_BAD_REQUEST): JsonResponse
    {
        return self::json(['error' => $error, 'error_description' => $description], $status);
    }

    /** @param array<string, mixed> $data */
    private static function json(array $data, int $status = Response::HTTP_OK): JsonResponse
    {
        return new JsonResponse($data, $status, ['Cache-Control' => 'no-store', 'Pragma' => 'no-cache', 'Access-Control-Allow-Origin' => '*']);
    }
}
