<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Controller;

use AjroudSoftwares\AdminBundle\Config\Action;
use AjroudSoftwares\AdminBundle\Datagrid\ListQuery;
use AjroudSoftwares\AdminBundle\Form\TranslationFields;
use AjroudSoftwares\AdminBundle\Http\AdminResponse;
use AjroudSoftwares\AdminBundle\Publishing\LiveGuard;
use AjroudSoftwares\AdminBundle\Resource\AdminResource;
use AjroudSoftwares\AdminBundle\Resource\ResourceRegistry;
use AjroudSoftwares\AdminBundle\Source\Entity\Source;
use AjroudSoftwares\AdminBundle\Source\SourceCheck;
use AjroudSoftwares\AdminBundle\Source\SourceEditor;
use AjroudSoftwares\AdminBundle\Source\SourceType;
use AjroudSoftwares\AdminBundle\Twig\TemplateResolver;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;

/**
 * The form of one source, in a dialog of the record's page: add, change, delete.
 *
 * @internal
 */
final readonly class SourceController
{
    public function __construct(
        private ResourceRegistry $registry,
        private ListQuery $lists,
        private SourceEditor $editor,
        private SourceCheck $check,
        private FormFactoryInterface $forms,
        private TranslationFields $translations,
        private AuthorizationCheckerInterface $authorization,
        private UrlGeneratorInterface $urls,
        private TranslatorInterface $translator,
        private TemplateResolver $templates,
        private Environment $twig,
        private ?LiveGuard $live = null,
    ) {
    }

    public function __invoke(Request $request, string $_admin, string $id, ?string $number = null): Response
    {
        $this->translations->prepare();
        $resource = $this->registry->get($_admin);
        if (!$this->authorization->isGranted($resource->metadata->attribute(Action::Edit))) {
            throw new AccessDeniedException(\sprintf('Changing records of admin "%s" denied.', $_admin));
        }
        if ($resource->config->getSources() === null) {
            throw new NotFoundHttpException(\sprintf('Admin "%s" does not call $config->sources().', $_admin));
        }
        $record = $this->lists->find($resource, $id) ?? throw new NotFoundHttpException(\sprintf('No "%s" record "%s" in this admin.', $_admin, $id));
        $source = $number === null ? $this->editor->next($resource, $record) : ($this->editor->find($resource, $record, (int) $number) ?? throw new NotFoundHttpException('No such source.'));
        $form = $this->forms->createNamed('source', SourceType::class, $source);
        $form->handleRequest($request);
        if ($form->isSubmitted()) {
            if ($this->live?->mayChange($resource, $record, [SourceEditor::INPUT]) === false) {
                $form->addError(new FormError($this->translator->trans('sources.problem.live', [], 'AjroudAdmin')));
            }
            $deleting = $number !== null && $request->request->has('delete');
            $citing = $deleting ? $this->check->citing($resource, $record, $source->number) : [];
            if ($citing !== []) {
                $form->addError(new FormError($this->translator->trans('sources.problem.cited', ['%fields%' => implode(', ', $citing)], 'AjroudAdmin')));
            }
            if ($deleting ? \count($form->getErrors()) === 0 : $form->isValid()) {
                $deleting ? $this->editor->delete($resource, $record, $source) : $this->editor->save($resource, $record, $source);

                return AdminResponse::done($request, $this->back($resource, $id));
            }
        }

        return new Response($this->twig->render($this->templates->resolve('sources/form.html.twig', $resource->name()), [
            'resource' => $resource, 'entity' => $record, 'source' => $source, 'form' => $form->createView(), 'back' => $this->back($resource, $id),
        ]), $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK);
    }

    private function back(AdminResource $resource, string $id): string
    {
        $action = $this->authorization->isGranted($resource->metadata->attribute(Action::Detail)) ? Action::Detail : Action::Edit;

        return $this->urls->generate($resource->metadata->routeName($action), ['id' => $id]);
    }
}
