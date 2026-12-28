<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Controller;

use AjroudSoftwares\AdminBundle\Http\AdminResponse;
use AjroudSoftwares\AdminBundle\Http\LocalUrl;
use AjroudSoftwares\AdminBundle\Action\ActionResult;
use AjroudSoftwares\AdminBundle\Config\Action;
use AjroudSoftwares\AdminBundle\Config\ActionScope;
use AjroudSoftwares\AdminBundle\Datagrid\ListQuery;
use AjroudSoftwares\AdminBundle\Export\CsvExporter;
use AjroudSoftwares\AdminBundle\Form\TranslationFields;
use AjroudSoftwares\AdminBundle\Publishing\RevisionRecorder;
use AjroudSoftwares\AdminBundle\Resource\ActionMetadata;
use AjroudSoftwares\AdminBundle\Resource\AdminResource;
use AjroudSoftwares\AdminBundle\Resource\ResourceRegistry;
use AjroudSoftwares\AdminBundle\Twig\TemplateResolver;
use AjroudSoftwares\AdminBundle\Upload\RecordFiles;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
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
 * Runs custom actions (#[AsAction]) and the built-in "delete-selected" batch action, and exports lists to CSV.
 * Actions that need confirmation show crud/action.html.twig first; every run is a POST with a CSRF token.
 *
 * @internal
 */
final readonly class ActionController
{
    public const string DELETE_SELECTED = 'delete-selected';

    public function __construct(
        private ResourceRegistry $registry,
        private ListQuery $lists,
        private TemplateResolver $templates,
        private Environment $twig,
        private AuthorizationCheckerInterface $authorization,
        private UrlGeneratorInterface $urls,
        private CsrfTokenManagerInterface $csrf,
        private TranslatorInterface $translator,
        private TranslationFields $translations,
        private CsvExporter $exporter,
        private RecordFiles $files,
        private ?RevisionRecorder $revisions = null,
    ) {
    }

    public function run(Request $request, string $_admin, string $action): Response
    {
        $resource = $this->resource($_admin);
        $definition = $this->definition($resource, $action);
        $records = $this->records($request, $resource, $definition);
        $back = $this->back($request, $resource);
        if ($definition->scope === ActionScope::Batch && $records === []) {
            $this->flash($request, 'error', $this->translator->trans('crud.flash.none_selected', [], 'AjroudAdmin'));

            return new RedirectResponse($back);
        }
        $confirmed = $request->isMethod('POST') && ($request->request->has('_confirmed') || !$definition->needsConfirmation());
        if (!$confirmed) {
            return new Response($this->twig->render($this->templates->resolve('crud/action.html.twig', $resource->name()), [
                'resource' => $resource,
                'action' => $definition,
                'records' => $records,
                'back' => $back,
                'token' => $this->csrf->getToken(self::tokenId($resource, $definition))->getValue(),
            ]));
        }
        if (!$this->csrf->isTokenValid(new CsrfToken(self::tokenId($resource, $definition), $request->request->getString('_token')))) {
            throw new AccessDeniedException('Invalid CSRF token.');
        }
        $result = $definition->name === self::DELETE_SELECTED ? $this->removeRecords($resource, $records) : $this->call($resource, $definition, $records);
        if ($result->response !== null) {
            return $result->response;
        }
        if ($result->message !== null) {
            $this->flash($request, $result->type, $this->translator->trans($result->message, $result->parameters, $result->domain));
        }
        return AdminResponse::done($request, $result->url ?? $back);
    }

    public function export(Request $request, string $_admin): Response
    {
        return $this->exporter->export($this->resource($_admin), $request);
    }

    /** CSRF token id of an action of an admin; templates get it with admin_action_token(). */
    public static function tokenId(AdminResource $resource, ActionMetadata $action): string
    {
        return \sprintf('ajroud_admin_action_%s_%s', $resource->name(), $action->name);
    }

    /** The built-in batch action of every admin whose delete page is enabled. */
    public static function deleteSelectedAction(): ActionMetadata
    {
        return new ActionMetadata(self::DELETE_SELECTED, '', ActionScope::Batch, 'crud.delete_selected', 'bi:trash', true, null, 'danger', domain: 'AjroudAdmin');
    }

    private function resource(string $name): AdminResource
    {
        $this->translations->prepare();
        $resource = $this->registry->get($name);
        if (!$this->authorization->isGranted($resource->metadata->attribute(Action::Index))) {
            throw new AccessDeniedException(\sprintf('Access to admin "%s" denied.', $name));
        }

        return $resource;
    }

    private function definition(AdminResource $resource, string $name): ActionMetadata
    {
        if ($name === self::DELETE_SELECTED) {
            if (!$this->authorization->isGranted($resource->metadata->attribute(Action::Delete))) {
                throw new AccessDeniedException('Deleting is not allowed here.');
            }

            return self::deleteSelectedAction();
        }
        $definition = $resource->metadata->action($name) ?? throw new NotFoundHttpException(\sprintf('Admin "%s" has no action "%s".', $resource->name(), $name));
        if (!$definition->readOnly && !$this->authorization->isGranted($resource->metadata->runAttribute())) {
            throw new AccessDeniedException(\sprintf('Action "%s" changes records of admin "%s", which this user may only see.', $name, $resource->name()));
        }
        if ($definition->role !== null && !$this->authorization->isGranted($definition->role)) {
            throw new AccessDeniedException(\sprintf('Action "%s" needs %s.', $name, $definition->role));
        }

        return $definition;
    }

    /**
     * The records an action runs on, each loaded within the admin's scope (unknown or out-of-scope ids are skipped
     * for a batch, a 404 for a row).
     *
     * @return list<object>
     */
    private function records(Request $request, AdminResource $resource, ActionMetadata $definition): array
    {
        if ($definition->scope === ActionScope::Page) {
            return [];
        }
        if ($definition->scope === ActionScope::Row) {
            $id = $request->query->getString('id');

            return [$this->lists->find($resource, $id) ?? throw new NotFoundHttpException(\sprintf('No "%s" record "%s" in this admin.', $resource->name(), $id))];
        }
        $records = [];
        foreach (array_unique(array_filter($request->request->all('ids'), \is_string(...))) as $id) {
            $record = $this->lists->find($resource, $id);
            if ($record !== null) {
                $records[] = $record;
            }
        }

        return $records;
    }

    /** @param list<object> $records */
    private function call(AdminResource $resource, ActionMetadata $definition, array $records): ActionResult
    {
        $target = $resource->actionTarget($definition);
        $callable = [$target, $definition->method];
        if (!\is_callable($callable)) {
            throw new \LogicException(\sprintf('Action method %s::%s() is missing.', $target::class, $definition->method));
        }
        foreach ($records as $record) {
            $this->revisions?->remember($resource, $record);
        }
        $result = match ($definition->scope) {
            ActionScope::Row => $callable($records[0]),
            ActionScope::Batch => $callable($records),
            ActionScope::Page => $callable(),
        };
        if (!$result instanceof ActionResult) {
            throw new \LogicException(\sprintf('Action %s::%s() must return an ActionResult.', $target::class, $definition->method));
        }
        $manager = $this->lists->manager($resource);
        $manager->flush(); // changes made by the action on its records
        foreach ($records as $record) {
            if ($manager->contains($record)) {
                $this->revisions?->recordNow($resource, $record, RevisionRecorder::ACTION, $definition->name);
            }
        }

        return $result;
    }

    /** @param list<object> $records */
    private function removeRecords(AdminResource $resource, array $records): ActionResult
    {
        $manager = $this->lists->manager($resource);
        foreach ($records as $record) {
            $manager->remove($record);
        }
        try {
            $this->files->flushDeletions($manager);
        } catch (ForeignKeyConstraintViolationException) {
            return ActionResult::error($this->translator->trans('crud.flash.delete_selected_failed', [], 'AjroudAdmin'));
        }

        return ActionResult::success($this->translator->trans('crud.flash.deleted_count', ['%count%' => (string) \count($records)], 'AjroudAdmin'));
    }

    /** Where to go after the action: the page it was started from (same site only), else the list. */
    private function back(Request $request, AdminResource $resource): string
    {
        $back = $request->request->all()['back'] ?? $request->query->all()['back'] ?? null;

        return LocalUrl::filter($back) ?? $this->urls->generate($resource->metadata->routeName(Action::Index));
    }

    private function flash(Request $request, string $type, string $message): void
    {
        $session = $request->hasSession() ? $request->getSession() : null;
        if ($session instanceof FlashBagAwareSessionInterface) {
            $session->getFlashBag()->add($type, $message);
        }
    }
}
