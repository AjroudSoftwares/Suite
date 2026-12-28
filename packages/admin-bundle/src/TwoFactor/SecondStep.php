<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\TwoFactor;

use AjroudSoftwares\AdminBundle\Http\AdminResponse;
use AjroudSoftwares\AdminBundle\Http\LocalUrl;
use AjroudSoftwares\AdminBundle\Routing\AdminRouteLoader;
use AjroudSoftwares\AdminBundle\TwoFactor\Entity\Enrolment;
use Symfony\Bundle\SecurityBundle\Security\FirewallMap;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;

/**
 * What a session knows about the second step: whether it was passed, the secret being set up, the page asked for.
 *
 * @internal
 */
final readonly class SecondStep
{
    private const string PASSED = '_ajroud_admin_two_factor';
    private const string TARGET = '_ajroud_admin_two_factor_target';
    private const string SECRET = '_ajroud_admin_two_factor_secret';

    public function __construct(private FirewallMap $firewalls, private TokenStorageInterface $tokens, private UrlGeneratorInterface $urls)
    {
    }

    /** Null without a session (API tokens). The firewalls of one context share their login, so also its second step. */
    public function firewall(Request $request): ?string
    {
        $config = $this->firewalls->getFirewallConfig($request);

        return $config === null || $config->isStateless() ? null : ($config->getContext() ?? $config->getName());
    }

    public function hasPassed(Request $request, Enrolment $enrolment): bool
    {
        return $request->hasSession() && $request->getSession()->get(self::PASSED) === $enrolment->version();
    }

    /** A login repeated in this session, as with HTTP basic, does not ask again. */
    public function pass(Request $request, Enrolment $enrolment): void
    {
        $request->getSession()->set(self::PASSED, $enrolment->version());
        $request->getSession()->remove(self::SECRET);
        $this->complete($request);
    }

    /** The login becomes whole. */
    public function complete(Request $request): void
    {
        $token = $this->tokens->getToken();
        if ($token instanceof PendingToken) {
            $request->getSession()->migrate(true);
            $this->tokens->setToken($token->original());
        }
    }

    /** The secret being set up, the same until the first right code. */
    public function newSecret(Request $request): string
    {
        $secret = $request->getSession()->get(self::SECRET);
        if (!\is_string($secret)) {
            $request->getSession()->set(self::SECRET, $secret = Totp::secret());
        }

        return $secret;
    }

    public function rememberTarget(Request $request): void
    {
        $isPage = \in_array($request->headers->get('Sec-Fetch-Dest', 'document'), ['document', 'iframe'], true) && !AdminResponse::isModal($request);
        if ($isPage && $request->isMethod('GET') && $request->hasSession()) {
            $request->getSession()->set(self::TARGET, $request->getRequestUri());
        }
    }

    /** The page asked for before the code, else the dashboard. */
    public function target(Request $request): string
    {
        return LocalUrl::filter($request->getSession()->remove(self::TARGET)) ?? $this->urls->generate(AdminRouteLoader::DASHBOARD);
    }
}
