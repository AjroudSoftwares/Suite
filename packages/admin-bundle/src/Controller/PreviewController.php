<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Controller;

use AjroudSoftwares\AdminBundle\Config\Action;
use AjroudSoftwares\AdminBundle\Datagrid\ListQuery;
use AjroudSoftwares\AdminBundle\Form\TranslationFields;
use AjroudSoftwares\AdminBundle\Publishing\PreviewLinks;
use AjroudSoftwares\AdminBundle\Publishing\PublishRight;
use AjroudSoftwares\AdminBundle\Publishing\Transitions;
use AjroudSoftwares\AdminBundle\Resource\ResourceRegistry;
use AjroudSoftwares\AdminBundle\Twig\TemplateResolver;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Twig\Environment;

/**
 * The preview links of a record, one for each language that has a text. For those who may change or publish it.
 *
 * @internal
 */
final readonly class PreviewController
{
    public function __construct(
        private ResourceRegistry $registry,
        private ListQuery $lists,
        private PreviewLinks $links,
        private PublishRight $right,
        private Transitions $transitions,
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
        if (!$this->authorization->isGranted($resource->metadata->attribute(Action::Index)) || !($this->right->mayEdit($resource) || $this->right->mayPublish($resource))) {
            throw new AccessDeniedException(\sprintf('Previewing records of admin "%s" denied.', $_admin));
        }
        if ($resource->config->getPreview() === null) {
            throw new NotFoundHttpException(\sprintf('Admin "%s" has no preview.', $_admin));
        }
        $record = $this->lists->find($resource, $id) ?? throw new NotFoundHttpException(\sprintf('No "%s" record "%s" in this admin.', $_admin, $id));
        $days = $request->query->getInt('days', PreviewLinks::DAYS[1]);
        $days = \in_array($days, PreviewLinks::DAYS, true) ? $days : PreviewLinks::DAYS[1];
        $links = [];
        foreach ([$this->translations->defaultLocale(), ...$this->translations->otherLocales()] as $locale) {
            if ($this->transitions->hasText($resource, $record, $locale)) {
                $links[$locale] = $this->links->url($resource, $record, $locale, $days);
            }
        }

        return new Response($this->twig->render($this->templates->resolve('publishing/preview.html.twig', $resource->name()), [
            'resource' => $resource,
            'entity' => $record,
            'links' => $links,
            'days' => $days,
            'choices' => PreviewLinks::DAYS,
            'until' => new \DateTimeImmutable(\sprintf('+%d days', $days)),
        ]));
    }
}
