<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\TwoFactor;

use AjroudSoftwares\AdminBundle\Config\AdminSettings;
use AjroudSoftwares\AdminBundle\Controller\TwoFactorController;
use AjroudSoftwares\AdminBundle\Resource\ResourceRegistry;
use AjroudSoftwares\AdminBundle\Routing\AdminRouteLoader;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManagerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Http\Event\AuthenticationTokenCreatedEvent;

/**
 * Between the password and the admin: a login that needs a code gets a PendingToken, which opens nothing, and what it
 * is refused leads to the page asking for the code. Any kind of login of the firewall is covered, "remember me" too.
 *
 * @internal
 */
final readonly class TwoFactorListener
{
    public function __construct(
        private Enrolments $enrolments,
        private SecondStep $step,
        private AdminSettings $settings,
        private ResourceRegistry $registry,
        private AccessDecisionManagerInterface $decisions,
        private TokenStorageInterface $tokens,
        private RequestStack $requests,
        private UrlGeneratorInterface $urls,
        private TwoFactorController $page,
        private bool $required,
    ) {
    }

    #[AsEventListener]
    public function onLogin(AuthenticationTokenCreatedEvent $event): void
    {
        $request = $this->requests->getMainRequest();
        $firewall = $request !== null ? $this->step->firewall($request) : null;
        if ($request === null || $firewall === null) {
            return;
        }
        $token = $event->getAuthenticatedToken();
        $enrolment = $this->enrolments->find($firewall, $token->getUserIdentifier());
        if ($enrolment !== null ? !$this->step->hasPassed($request, $enrolment) : $this->required && $this->opensTheAdmin($token)) {
            $event->setAuthenticatedToken(new PendingToken($token));
        }
    }

    /** Before Symfony's own listener (priority 1), which would show the login page. */
    #[AsEventListener(event: KernelEvents::EXCEPTION, priority: 2)]
    public function onAccessDenied(ExceptionEvent $event): void
    {
        $error = $event->getThrowable();
        while ($error !== null && !$error instanceof AccessDeniedException) {
            $error = $error->getPrevious();
        }
        if ($error === null || !$event->isMainRequest() || !$this->tokens->getToken() instanceof PendingToken) {
            return;
        }
        $request = $event->getRequest();
        if ($request->attributes->get('_route') === AdminRouteLoader::TWO_FACTOR) {
            // The page asking for the code is itself behind the rules of security.yaml: it is shown from here.
            $event->allowCustomResponseCode();
            $event->setResponse(($this->page)($request));

            return;
        }
        $this->step->rememberTarget($request);
        $event->setResponse(new RedirectResponse($this->urls->generate(AdminRouteLoader::TWO_FACTOR)));
    }

    private function opensTheAdmin(TokenInterface $token): bool
    {
        $roles = [$this->settings->role, ...array_keys($this->settings->access)];
        foreach ($this->registry->all() as $metadata) {
            $roles[] = $metadata->role;
        }

        return array_any(array_unique(array_filter($roles)), fn (string $role): bool => $this->decisions->decide($token, [$role]));
    }
}
