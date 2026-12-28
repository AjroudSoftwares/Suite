<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Controller;

use AjroudSoftwares\AdminBundle\Config\Action;
use AjroudSoftwares\AdminBundle\Datagrid\ListQuery;
use AjroudSoftwares\AdminBundle\Http\LocalUrl;
use AjroudSoftwares\AdminBundle\Publishing\PublishRight;
use AjroudSoftwares\AdminBundle\Publishing\Schedules;
use AjroudSoftwares\AdminBundle\Publishing\Transitions;
use AjroudSoftwares\AdminBundle\Resource\AdminResource;
use AjroudSoftwares\AdminBundle\Resource\ResourceRegistry;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Plans a publication, or cancels it: for those who may publish.
 *
 * @internal
 */
final readonly class ScheduleController
{
    public function __construct(
        private ResourceRegistry $registry,
        private ListQuery $lists,
        private Schedules $schedules,
        private Transitions $transitions,
        private PublishRight $right,
        private AuthorizationCheckerInterface $authorization,
        private TokenStorageInterface $tokens,
        private CsrfTokenManagerInterface $csrf,
        private UrlGeneratorInterface $urls,
        private TranslatorInterface $translator,
    ) {
    }

    public function __invoke(Request $request, string $_admin, string $id): RedirectResponse
    {
        $resource = $this->registry->get($_admin);
        if (!$this->authorization->isGranted($resource->metadata->attribute(Action::Index)) || !$this->right->mayPublish($resource)) {
            throw new AccessDeniedException(\sprintf('Publishing records of admin "%s" denied.', $_admin));
        }
        if (!$this->csrf->isTokenValid(new CsrfToken(PublishingController::CSRF_ID, $request->request->getString('_token')))) {
            throw new AccessDeniedException('Invalid CSRF token.');
        }
        if ($resource->config->getPublishing()?->isSchedulable() !== true || $this->lists->find($resource, $id) === null) {
            throw new NotFoundHttpException(\sprintf('Nothing to plan for "%s" record "%s".', $_admin, $id));
        }
        if ($request->request->has('cancel')) {
            $this->schedules->cancel($request->request->getInt('cancel'), $_admin, $id);
            $this->flash($request, 'success', 'publishing.schedule.cancelled');
        } else {
            $error = $this->plan($request, $resource, $id);
            $this->flash($request, $error === null ? 'success' : 'error', $error ?? 'publishing.schedule.planned');
        }
        $url = $this->authorization->isGranted($resource->metadata->attribute(Action::Detail))
            ? $this->urls->generate($resource->metadata->routeName(Action::Detail), ['id' => $id])
            : $this->urls->generate($resource->metadata->routeName(Action::Index));

        return new RedirectResponse(LocalUrl::filter($request->request->all()['back'] ?? null) ?? $url);
    }

    /** @return string|null why not */
    private function plan(Request $request, AdminResource $resource, string $id): ?string
    {
        $due = \DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', substr($request->request->getString('due'), 0, 16));
        if ($due === false || $due <= new \DateTimeImmutable()) {
            return 'publishing.schedule.past';
        }
        $transition = $request->request->getString('transition');
        $locale = $request->request->getString('locale');
        if (!\in_array($transition, $this->transitions->schedulable($resource), true) || !\in_array($locale, $this->transitions->locales($resource), true)) {
            return 'publishing.error.state';
        }
        $this->schedules->plan($resource, $id, $locale, $transition, $due, $this->tokens->getToken()?->getUserIdentifier() ?? '');

        return null;
    }

    private function flash(Request $request, string $type, string $key): void
    {
        $session = $request->hasSession() ? $request->getSession() : null;
        if ($session instanceof FlashBagAwareSessionInterface) {
            $session->getFlashBag()->add($type, $this->translator->trans($key, [], 'AjroudAdmin'));
        }
    }
}
