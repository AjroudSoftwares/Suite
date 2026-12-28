<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Controller;

use AjroudSoftwares\AdminBundle\Change\HeldChanges;
use AjroudSoftwares\AdminBundle\Config\Action;
use AjroudSoftwares\AdminBundle\Datagrid\ListQuery;
use AjroudSoftwares\AdminBundle\Form\TranslationFields;
use AjroudSoftwares\AdminBundle\Http\LocalUrl;
use AjroudSoftwares\AdminBundle\Publishing\PlaceLabels;
use AjroudSoftwares\AdminBundle\Publishing\PublishRight;
use AjroudSoftwares\AdminBundle\Publishing\RecordStates;
use AjroudSoftwares\AdminBundle\Publishing\TransitionRefused;
use AjroudSoftwares\AdminBundle\Publishing\Transitions;
use AjroudSoftwares\AdminBundle\Resource\AdminResource;
use AjroudSoftwares\AdminBundle\Resource\ResourceRegistry;
use AjroudSoftwares\AdminBundle\Twig\ValueFormatter;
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
 * The buttons of the publishing card: change the state of a record, drop a change that waits.
 *
 * @internal
 */
final readonly class PublishingController
{
    public const string CSRF_ID = 'ajroud_admin_publishing';

    public function __construct(
        private ResourceRegistry $registry,
        private ListQuery $lists,
        private Transitions $transitions,
        private RecordStates $states,
        private PlaceLabels $labels,
        private PublishRight $right,
        private HeldChanges $held,
        private TranslationFields $translations,
        private ValueFormatter $formatter,
        private AuthorizationCheckerInterface $authorization,
        private TokenStorageInterface $tokens,
        private CsrfTokenManagerInterface $csrf,
        private UrlGeneratorInterface $urls,
        private TranslatorInterface $translator,
    ) {
    }

    public function transition(Request $request, string $_admin, string $id): RedirectResponse
    {
        $resource = $this->resource($request, $_admin);
        if ($resource->config->getPublishing() === null) {
            throw new NotFoundHttpException(\sprintf('Admin "%s" has no workflow.', $_admin));
        }
        $record = $this->lists->find($resource, $id) ?? throw new NotFoundHttpException(\sprintf('No "%s" record "%s" in this admin.', $_admin, $id));
        $name = $request->request->getString('transition');
        $locale = $request->request->getString('locale') ?: $this->translations->defaultLocale();
        try {
            $this->transitions->apply($resource, $record, $name, $locale);
            $this->flash($request, 'success', $this->translator->trans('publishing.flash.done', [
                '%item%' => $this->formatter->record($record),
                '%locale%' => strtoupper($locale),
                '%place%' => $this->labels->label($this->states->place($resource, $record, $locale)),
            ], 'AjroudAdmin'));
        } catch (TransitionRefused $e) {
            $this->flash($request, 'error', $e->getMessage());
        }

        return $this->back($request, $resource, $id);
    }

    /** By someone who may publish, or by the author of the change. */
    public function discard(Request $request, string $_admin, string $change): RedirectResponse
    {
        $resource = $this->resource($request, $_admin);
        $held = $this->held->get((int) $change, $_admin);
        if ($held !== null) {
            if (!$this->right->mayPublish($resource) && ($held->app !== null || $held->username !== $this->tokens->getToken()?->getUserIdentifier())) {
                throw new AccessDeniedException('Only its author or someone who may publish can discard this change.');
            }
            $this->held->remove((int) $held->getId());
            $this->flash($request, 'success', $this->translator->trans('publishing.flash.discarded', [], 'AjroudAdmin'));
        }

        return $this->back($request, $resource, $held?->record);
    }

    private function resource(Request $request, string $name): AdminResource
    {
        $this->translations->prepare();
        $resource = $this->registry->get($name);
        if (!$this->authorization->isGranted($resource->metadata->attribute(Action::Index)) || !($this->right->mayEdit($resource) || $this->right->mayPublish($resource))) {
            throw new AccessDeniedException(\sprintf('Changing records of admin "%s" denied.', $name));
        }
        if (!$this->csrf->isTokenValid(new CsrfToken(self::CSRF_ID, $request->request->getString('_token')))) {
            throw new AccessDeniedException('Invalid CSRF token.');
        }

        return $resource;
    }

    private function back(Request $request, AdminResource $resource, ?string $id): RedirectResponse
    {
        $metadata = $resource->metadata;
        $url = $id !== null && $this->authorization->isGranted($metadata->attribute(Action::Detail))
            ? $this->urls->generate($metadata->routeName(Action::Detail), ['id' => $id])
            : $this->urls->generate($metadata->routeName(Action::Index));

        return new RedirectResponse(LocalUrl::filter($request->request->all()['back'] ?? null) ?? $url);
    }

    private function flash(Request $request, string $type, string $message): void
    {
        $session = $request->hasSession() ? $request->getSession() : null;
        if ($session instanceof FlashBagAwareSessionInterface) {
            $session->getFlashBag()->add($type, $message);
        }
    }
}
