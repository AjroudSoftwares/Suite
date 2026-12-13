<?php

declare(strict_types=1);

namespace App\Security;

use App\Api\AgentAccess;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAuthenticationException;
use Symfony\Component\Security\Http\Authenticator\AbstractAuthenticator;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Passport;
use Symfony\Component\Security\Http\Authenticator\Passport\SelfValidatingPassport;
use Symfony\Component\Security\Http\EntryPoint\AuthenticationEntryPointInterface;

/**
 * Content API: "Authorization: Bearer <CONTENT_API_TOKEN>". The request then acts as the admin named in
 * CONTENT_API_USER (so createdBy/modifiedBy are filled). That token is off while either setting is empty.
 * With the Enterprise module mcp (AgentAccess), OAuth access tokens of AI agents work too: they act as the admin who
 * approved them, and 401 answers point to the OAuth metadata so clients such as Claude can start the login.
 */
final class ContentApiAuthenticator extends AbstractAuthenticator implements AuthenticationEntryPointInterface
{
    private const MIN_TOKEN_LENGTH = 32;

    public function __construct(
        #[Autowire('%env(default::CONTENT_API_TOKEN)%')]
        private readonly ?string $token,
        #[Autowire('%env(default::CONTENT_API_USER)%')]
        private readonly ?string $username,
        private readonly ?AgentAccess $agents = null,
    ) {
    }

    public function supports(Request $request): bool
    {
        return true;
    }

    public function authenticate(Request $request): Passport
    {
        $expected = (string) $this->token;
        $enabled = strlen($expected) >= self::MIN_TOKEN_LENGTH && (string) $this->username !== '';
        $given = (string) preg_replace('/^Bearer\s+/i', '', (string) $request->headers->get('Authorization'));
        if ($enabled && hash_equals($expected, $given)) {
            return new SelfValidatingPassport(new UserBadge((string) $this->username));
        }
        $agent = $given !== '' ? $this->agents?->authenticate($given) : null;
        if ($agent !== null) {
            $passport = new SelfValidatingPassport(new UserBadge($agent['user']));
            $passport->setAttribute(AgentAccess::TOKEN_ATTRIBUTE, $agent['grant']);

            return $passport;
        }

        throw new CustomUserMessageAuthenticationException($enabled || $this->agents !== null ? 'Invalid token.' : 'The content API is not enabled.');
    }

    public function createToken(Passport $passport, string $firewallName): TokenInterface
    {
        $token = parent::createToken($passport, $firewallName);
        $grant = $passport->getAttribute(AgentAccess::TOKEN_ATTRIBUTE);
        if (\is_string($grant)) {
            $token->setAttribute(AgentAccess::TOKEN_ATTRIBUTE, $grant);
        }

        return $token;
    }

    public function onAuthenticationSuccess(Request $request, TokenInterface $token, string $firewallName): ?Response
    {
        return null;
    }

    public function onAuthenticationFailure(Request $request, AuthenticationException $exception): Response
    {
        return $this->unauthorized(strtr($exception->getMessageKey(), $exception->getMessageData()), $request->headers->has('Authorization'));
    }

    public function start(Request $request, ?AuthenticationException $authException = null): Response
    {
        return $this->unauthorized('Authentication required.', false);
    }

    private function unauthorized(string $message, bool $invalidToken): JsonResponse
    {
        $response = new JsonResponse(['error' => $message], Response::HTTP_UNAUTHORIZED);
        if ($this->agents !== null) {
            $response->headers->set('WWW-Authenticate', \sprintf('Bearer resource_metadata="%s"%s', $this->agents->resourceMetadataUrl(), $invalidToken ? ', error="invalid_token"' : ''));
        }

        return $response;
    }
}
