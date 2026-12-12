<?php

declare(strict_types=1);

namespace App\Security;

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
 * CONTENT_API_USER (so createdBy/modifiedBy are filled). The API is off while either setting is empty.
 */
final class ContentApiAuthenticator extends AbstractAuthenticator implements AuthenticationEntryPointInterface
{
    private const MIN_TOKEN_LENGTH = 32;

    public function __construct(
        #[Autowire('%env(default::CONTENT_API_TOKEN)%')]
        private readonly ?string $token,
        #[Autowire('%env(default::CONTENT_API_USER)%')]
        private readonly ?string $username,
    ) {
    }

    public function supports(Request $request): bool
    {
        return true;
    }

    public function authenticate(Request $request): Passport
    {
        $expected = (string) $this->token;
        if (strlen($expected) < self::MIN_TOKEN_LENGTH || (string) $this->username === '') {
            throw new CustomUserMessageAuthenticationException('The content API is not enabled.');
        }
        $given = (string) preg_replace('/^Bearer\s+/i', '', (string) $request->headers->get('Authorization'));
        if (!hash_equals($expected, $given)) {
            throw new CustomUserMessageAuthenticationException('Invalid token.');
        }

        return new SelfValidatingPassport(new UserBadge((string) $this->username));
    }

    public function onAuthenticationSuccess(Request $request, TokenInterface $token, string $firewallName): ?Response
    {
        return null;
    }

    public function onAuthenticationFailure(Request $request, AuthenticationException $exception): Response
    {
        return new JsonResponse(['error' => strtr($exception->getMessageKey(), $exception->getMessageData())], Response::HTTP_UNAUTHORIZED);
    }

    public function start(Request $request, ?AuthenticationException $authException = null): Response
    {
        return new JsonResponse(['error' => 'Authentication required.'], Response::HTTP_UNAUTHORIZED);
    }
}
