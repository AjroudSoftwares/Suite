<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Controller;

use AjroudSoftwares\AdminBundle\Config\Action;
use AjroudSoftwares\AdminBundle\Datagrid\ListQuery;
use AjroudSoftwares\AdminBundle\Form\TranslationFields;
use AjroudSoftwares\AdminBundle\Publishing\Comparison;
use AjroudSoftwares\AdminBundle\Publishing\RevisionRecorder;
use AjroudSoftwares\AdminBundle\Publishing\RevisionStore;
use AjroudSoftwares\AdminBundle\Resource\ResourceRegistry;
use AjroudSoftwares\AdminBundle\Twig\TemplateResolver;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Twig\Environment;

/**
 * The history of a record: its versions, and what one of them changed (?revision=ID), compared with the version before
 * it or with the record as it is now (?with=current).
 *
 * @internal
 */
final readonly class HistoryController
{
    public function __construct(
        private ResourceRegistry $registry,
        private ListQuery $lists,
        private RevisionStore $store,
        private RevisionRecorder $recorder,
        private Comparison $comparison,
        private TranslationFields $translations,
        private AuthorizationCheckerInterface $authorization,
        private TemplateResolver $templates,
        private Environment $twig,
    ) {
    }

    public function __invoke(Request $request, string $_admin, string $id): Response
    {
        $this->translations->prepare();
        $resource = $this->registry->get($_admin);
        if (!$this->authorization->isGranted($resource->metadata->attribute(Action::Detail))) {
            throw new AccessDeniedException(\sprintf('Reading records of admin "%s" denied.', $_admin));
        }
        $rules = $resource->config->getRevisions() ?? throw new NotFoundHttpException(\sprintf('Admin "%s" keeps no history.', $_admin));
        $record = $this->lists->find($resource, $id) ?? throw new NotFoundHttpException(\sprintf('No "%s" record "%s" in this admin.', $_admin, $id));
        $revisions = $this->store->latest($resource->name(), $this->lists->identifierValue($resource, $record), $rules->keep);
        $wanted = $request->query->getInt('revision', (int) ($revisions[0] ?? null)?->getId());
        $position = array_find_key($revisions, static fn ($revision): bool => $revision->getId() === $wanted);
        if ($revisions !== [] && $position === null) {
            throw new NotFoundHttpException('This version is not kept any more.');
        }
        $selected = $position !== null ? $revisions[$position] : null;
        $withCurrent = $request->query->getString('with') === 'current';
        $previous = $position !== null ? $revisions[$position + 1] ?? null : null;
        $rows = match (true) {
            $selected === null => [],
            $withCurrent => $this->comparison->rows($resource, $selected->snapshot, $this->recorder->current($resource, $record)),
            $previous === null => [],
            default => $this->comparison->rows($resource, $previous->snapshot, $selected->snapshot),
        };

        return new Response($this->twig->render($this->templates->resolve('publishing/history.html.twig', $resource->name()), [
            'resource' => $resource,
            'entity' => $record,
            'revisions' => $revisions,
            'selected' => $selected,
            'previous' => $previous,
            'with_current' => $withCurrent,
            'rows' => $rows,
        ]));
    }
}
