<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Controller;

use AjroudSoftwares\AdminBundle\Http\AdminResponse;
use AjroudSoftwares\AdminBundle\Http\LocalUrl;
use AjroudSoftwares\AdminBundle\Config\Action;
use AjroudSoftwares\AdminBundle\Datagrid\ListQuery;
use AjroudSoftwares\AdminBundle\Field\FieldType;
use AjroudSoftwares\AdminBundle\Field\Page;
use AjroudSoftwares\AdminBundle\Form\CrudFormFactory;
use Symfony\Component\PropertyAccess\PropertyAccessorInterface;
use AjroudSoftwares\AdminBundle\Form\TranslationFields;
use AjroudSoftwares\AdminBundle\Form\RecordSaver;
use AjroudSoftwares\AdminBundle\Change\HeldChanges;
use AjroudSoftwares\AdminBundle\Editing\EditSessions;
use AjroudSoftwares\AdminBundle\Publishing\LiveGuard;
use AjroudSoftwares\AdminBundle\Publishing\RecordStates;
use AjroudSoftwares\AdminBundle\Publishing\RevisionRestorer;
use AjroudSoftwares\AdminBundle\Publishing\RevisionSource;
use AjroudSoftwares\AdminBundle\Resource\AdminResource;
use AjroudSoftwares\AdminBundle\Resource\ResourceRegistry;
use AjroudSoftwares\AdminBundle\Twig\TemplateResolver;
use AjroudSoftwares\AdminBundle\Twig\ValueFormatter;
use AjroudSoftwares\AdminBundle\Upload\RecordFiles;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;

/**
 * Serves the five pages of every admin; the route tells which admin (_admin). Thin on purpose: access check,
 * one call to a service, render. Templates: crud/index, crud/form (new and edit), crud/detail, crud/delete.
 *
 * @internal
 */
final readonly class CrudController
{
    public function __construct(
        private ResourceRegistry $registry,
        private ListQuery $lists,
        private CrudFormFactory $forms,
        private TemplateResolver $templates,
        private Environment $twig,
        private AuthorizationCheckerInterface $authorization,
        private UrlGeneratorInterface $urls,
        private CsrfTokenManagerInterface $csrf,
        private TranslatorInterface $translator,
        private ValueFormatter $formatter,
        private TranslationFields $translations,
        private RecordSaver $saver,
        private RecordFiles $files,
        private PropertyAccessorInterface $properties,
        private ?HeldChanges $held = null,
        private ?LiveGuard $guard = null,
        private ?RecordStates $states = null,
        private ?RevisionRestorer $restorer = null,
        private ?EditSessions $editing = null,
    ) {
    }

    public function index(Request $request, string $_admin): Response
    {
        $resource = $this->resource($_admin, Action::Index);

        $list = $this->lists->list($resource, $request);
        $this->states?->preload($resource, $list->items);

        return $this->render($resource, 'crud/index.html.twig', ['list' => $list]);
    }

    public function new(Request $request, string $_admin): Response
    {
        $resource = $this->resource($_admin, Action::New);
        $entity = $resource->admin->createEntity($resource->metadata->entity);
        $this->prefill($request, $resource, $entity);

        return $this->form($request, $resource, $entity, Action::New);
    }

    public function edit(Request $request, string $_admin, string $id): Response
    {
        $resource = $this->resource($_admin, Action::Edit);

        return $this->form($request, $resource, $this->find($resource, $id), Action::Edit);
    }

    public function detail(string $_admin, string $id): Response
    {
        $resource = $this->resource($_admin, Action::Detail);

        $entity = $this->find($resource, $id);

        return $this->render($resource, 'crud/detail.html.twig', ['entity' => $entity, 'translations' => $this->translations->load($entity)]);
    }

    public function delete(Request $request, string $_admin, string $id): Response
    {
        $resource = $this->resource($_admin, Action::Delete);
        $entity = $this->find($resource, $id);
        if (!$request->isMethod('POST')) {
            return $this->render($resource, 'crud/delete.html.twig', ['entity' => $entity]);
        }
        $token = new CsrfToken(self::deleteTokenId($resource, $id), $request->request->getString('_token'));
        if (!$this->csrf->isTokenValid($token)) {
            throw new AccessDeniedException('Invalid CSRF token.');
        }
        $manager = $this->lists->manager($resource);
        $item = $this->formatter->record($entity);
        try {
            $manager->remove($entity);
            $this->files->flushDeletions($manager);
        } catch (ForeignKeyConstraintViolationException) {
            $this->flash($request, 'error', 'crud.flash.delete_failed', $item);

            return $this->done($request, $this->url($resource, Action::Detail, $id));
        }
        $this->flash($request, 'success', 'crud.flash.deleted', $item);

        return $this->done($request, $this->url($resource, Action::Index));
    }

    /** JSON search used by relation fields with ->autocomplete(): {"results": [{"id", "text"}]}, 20 at most. */
    public function autocomplete(Request $request, string $_admin): JsonResponse
    {
        $resource = $this->resource($_admin, Action::Autocomplete);
        $results = [];
        foreach ($this->lists->search($resource, trim($request->query->getString('q')), 20) as $record) {
            $results[] = ['id' => $this->lists->identifierValue($resource, $record), 'text' => $this->formatter->record($record)];
        }

        return new JsonResponse(['results' => $results]);
    }

    /**
     * After a successful save or delete: a redirect, or, in a dialog (header X-Admin-Modal), 204 with the URL in
     * X-Admin-Modal-Done, so admin.js closes the dialog and goes there.
     */
    private function done(Request $request, string $url, bool $allowBack = true): Response
    {
        // ?back=… (a local URL) returns to the page the form was opened from, e.g. a parent's detail page.
        $back = $allowBack ? LocalUrl::filter($request->query->all()['back'] ?? null) : null;

        return AdminResponse::done($request, $back ?? $url);
    }

    /** CSRF token id of the delete form of one record; templates get the token with admin_delete_token(). */
    public static function deleteTokenId(AdminResource $resource, string $id): string
    {
        return \sprintf('ajroud_admin_delete_%s_%s', $resource->name(), $id);
    }

    private function form(Request $request, AdminResource $resource, object $entity, Action $action): Response
    {
        $creating = $action === Action::New;
        $id = $creating ? '' : $this->lists->identifierValue($resource, $entity);
        $form = $this->forms->create($resource, $entity, $creating);
        $editing = $this->editing?->open($request, $resource, $id, $form);
        $form->handleRequest($request);
        $change = $request->query->has(HeldChanges::PARAMETER) ? $this->held?->find($request->query->getInt(HeldChanges::PARAMETER), $resource->name(), $creating ? null : $id) : null;
        $revision = $creating ? null : $this->restorer?->open($request, $resource, $entity, $form);
        $change ??= $creating || $revision !== null ? null : $this->guard?->pending($resource, $entity);
        if ($change !== null && !$form->isSubmitted()) {
            $this->held?->fill($form, $change);
        }
        $editing?->fill($form);
        $item = $creating ? '' : $this->formatter->record($entity); // now: holding a change forgets the record
        $mayBeSaved = $editing?->mayBeSaved() !== false;
        if (!$creating && $mayBeSaved && $form->isSubmitted() && $form->isValid() && $this->guard?->hold($resource, $entity, $form, $request) === true) {
            $this->editing?->saved($resource, $id);
            $this->flash($request, 'success', 'publishing.flash.held', $item);

            return $this->done($request, $this->url($resource, Action::Index));
        }
        if ($mayBeSaved && $form->isSubmitted() && $form->isValid()) {
            $ended = $this->saver->save($resource, $entity, $form, $creating, RevisionSource::of($change, $revision));
            if ($change !== null) {
                $this->held?->remove((int) $change->getId());
            }
            $this->editing?->saved($resource, $id);
            $this->flash($request, 'success', $action === Action::New ? 'crud.flash.created' : 'crud.flash.updated', $this->formatter->record($entity));
            if ($ended !== []) {
                $this->flash($request, 'info', 'publishing.flash.returned', $this->formatter->record($entity));
            }
            $id = $this->lists->identifierValue($resource, $entity);

            return match ($request->request->getString('_action')) {
                'continue' => $this->done($request, $this->url($resource, Action::Edit, $id), false),
                'another' => $this->done($request, $this->url($resource, Action::New), false),
                default => $this->done($request, $this->url($resource, Action::Index)),
            };
        }

        return $this->render($resource, 'crud/form.html.twig', [
            'form' => $form->createView(),
            'entity' => $entity,
            'action' => $action->value,
            'change' => $change,
            'revision' => $revision,
            'editing' => $editing,
        ], $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK);
    }

    /**
     * ?prefill[<relation field>]=<id> preselects a record in the create form (the "add" button of a children field),
     * only for single relation fields of the form, and only with a record the target admin's scope allows.
     */
    private function prefill(Request $request, AdminResource $resource, object $entity): void
    {
        foreach ($request->query->all('prefill') as $name => $id) {
            $field = $resource->field((string) $name);
            $target = $field?->getTargetEntity();
            if (!\is_string($id) || $field === null || $target === null || $field->type !== FieldType::Relation || $field->isMultiple() || !$field->isOn(Page::Form)) {
                continue;
            }
            $metadata = $this->registry->forEntity($target);
            $record = $metadata !== null ? $this->lists->find($this->registry->get($metadata->name), $id) : null;
            if ($record !== null) {
                $this->properties->setValue($entity, $field->name, $record);
            }
        }
    }

    private function resource(string $name, Action $action): AdminResource
    {
        $this->translations->prepare();
        $resource = $this->registry->get($name);
        if (!$this->authorization->isGranted($resource->metadata->attribute($action))) {
            throw new AccessDeniedException(\sprintf('Access to the "%s" page of admin "%s" denied.', $action->value, $name));
        }

        return $resource;
    }

    private function find(AdminResource $resource, string $id): object
    {
        return $this->lists->find($resource, $id) ?? throw new NotFoundHttpException(\sprintf('No "%s" record "%s" in this admin.', $resource->name(), $id));
    }

    /** @param array<string, mixed> $parameters */
    private function render(AdminResource $resource, string $template, array $parameters, int $status = Response::HTTP_OK): Response
    {
        $html = $this->twig->render($this->templates->resolve($template, $resource->name()), ['resource' => $resource] + $parameters);

        return new Response($html, $status);
    }

    private function url(AdminResource $resource, Action $action, ?string $id = null): string
    {
        return $this->urls->generate($resource->metadata->routeName($action), $id !== null ? ['id' => $id] : []);
    }

    private function flash(Request $request, string $type, string $message, string $item): void
    {
        $session = $request->hasSession() ? $request->getSession() : null;
        if ($session instanceof FlashBagAwareSessionInterface) {
            $session->getFlashBag()->add($type, $this->translator->trans($message, ['%item%' => $item], 'AjroudAdmin'));
        }
    }
}
