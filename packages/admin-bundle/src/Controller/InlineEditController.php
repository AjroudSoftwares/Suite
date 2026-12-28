<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Controller;

use AjroudSoftwares\AdminBundle\Config\Action;
use AjroudSoftwares\AdminBundle\Datagrid\ListQuery;
use AjroudSoftwares\AdminBundle\Field\Page;
use AjroudSoftwares\AdminBundle\Form\CrudFormFactory;
use AjroudSoftwares\AdminBundle\Form\RecordSaver;
use AjroudSoftwares\AdminBundle\Form\TranslationFields;
use AjroudSoftwares\AdminBundle\Publishing\LiveGuard;
use AjroudSoftwares\AdminBundle\Publishing\RevisionRecorder;
use AjroudSoftwares\AdminBundle\Resource\ResourceRegistry;
use AjroudSoftwares\AdminBundle\Twig\TemplateResolver;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\PropertyAccess\PropertyAccessorInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Twig\Environment;

/**
 * Inline editing on the list (Field::editableInList()). GET answers the one-field form as an HTML fragment
 * (crud/_inline_form.html.twig); POST saves it like the edit form (validation, CSRF, beforeSave/afterSave) and
 * answers the cell's new display, or 422 with the form and its errors. admin.js puts either into the cell.
 *
 * @internal
 */
final readonly class InlineEditController
{
    public function __construct(
        private ResourceRegistry $registry,
        private ListQuery $lists,
        private CrudFormFactory $forms,
        private TemplateResolver $templates,
        private Environment $twig,
        private AuthorizationCheckerInterface $authorization,
        private TranslationFields $translations,
        private PropertyAccessorInterface $properties,
        private RecordSaver $saver,
        private ?LiveGuard $guard = null,
        private ?RevisionRecorder $revisions = null,
    ) {
    }

    public function __invoke(Request $request, string $_admin, string $id, string $field): Response
    {
        $this->translations->prepare();
        $resource = $this->registry->get($_admin);
        if (!$this->authorization->isGranted($resource->metadata->attribute(Action::Edit))) {
            throw new AccessDeniedException(\sprintf('Editing records of admin "%s" denied.', $_admin));
        }
        $definition = $resource->field($field);
        if ($definition === null || !$definition->isEditableInList() || !$definition->isOn(Page::Index)) {
            throw new NotFoundHttpException(\sprintf('Field "%s" of admin "%s" cannot be edited from the list.', $field, $_admin));
        }
        $entity = $this->lists->find($resource, $id) ?? throw new NotFoundHttpException(\sprintf('No "%s" record "%s" in this admin.', $_admin, $id));

        if ($request->isMethod('POST')) {
            $this->revisions?->remember($resource, $entity);
        }
        $form = $this->forms->create($resource, $entity, false, $field);
        $form->handleRequest($request);
        if ($form->isSubmitted()) {
            $this->guard?->refuse($resource, $entity, $form);
        }
        if ($form->isSubmitted() && $form->isValid()) {
            $this->saver->save($resource, $entity, $form, false);

            return new Response($this->twig->render($this->templates->resolveField($definition, $resource->name()), [
                'field' => $definition,
                'value' => $this->properties->isReadable($entity, $field) ? $this->properties->getValue($entity, $field) : null,
                'entity' => $entity,
                'resource' => $resource,
                'page' => Page::Index->value,
            ]));
        }

        $html = $this->twig->render($this->templates->resolve('crud/_inline_form.html.twig', $resource->name()), [
            'resource' => $resource,
            'field' => $definition,
            'entity' => $entity,
            'form' => $form->createView(),
        ]);

        return new Response($html, $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK);
    }
}
