<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Mcp;

use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Core\Exception\BadCredentialsException;
use Symfony\Component\Security\Http\Authenticator\AbstractAuthenticator;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Passport;
use Symfony\Component\Security\Http\Authenticator\Passport\SelfValidatingPassport;
use Symfony\Component\Security\Http\EntryPoint\AuthenticationEntryPointInterface;

/**
 * Authenticator of the firewall of the MCP endpoint: an app acts as the person who approved it, loaded by the
 * firewall's user provider. Its 401 answers tell the app where to log in.
 */
final class McpAuthenticator extends AbstractAuthenticator implements AuthenticationEntryPointInterface
{
    public function __construct(private readonly AgentTokens $tokens)
    {
    }

    public function supports(Request $request): bool
    {
        return true;
    }

    public function authenticate(Request $request): Passport
    {
        preg_match('/^Bearer +(\S+)$/i', (string) $request->headers->get('Authorization'), $match);
        $grant = $this->tokens->authenticate($match[1] ?? '') ?? throw new BadCredentialsException();
        $passport = new SelfValidatingPassport(new UserBadge($grant->getUsername()));
        $passport->setAttribute(AgentTokens::TOKEN_ATTRIBUTE, (string) $grant->getId());

        return $passport;
    }

    public function createToken(Passport $passport, string $firewallName): TokenInterface
    {
        $token = parent::createToken($passport, $firewallName);
        $token->setAttribute(AgentTokens::TOKEN_ATTRIBUTE, $passport->getAttribute(AgentTokens::TOKEN_ATTRIBUTE));

        return $token;
    }

    public function onAuthenticationSuccess(Request $request, TokenInterface $token, string $firewallName): ?Response
    {
        return null;
    }

    public function onAuthenticationFailure(Request $request, AuthenticationException $exception): Response
    {
        return $this->start($request, $exception);
    }

    public function start(Request $request, ?AuthenticationException $authException = null): Response
    {
        return new JsonResponse(
            ['error' => 'Log in with OAuth: the WWW-Authenticate header says where.'],
            Response::HTTP_UNAUTHORIZED,
            ['WWW-Authenticate' => $this->tokens->challenge($request->headers->has('Authorization'))],
        );
    }
}
