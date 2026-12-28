<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Controller;

use AjroudSoftwares\AdminBundle\Config\Action;
use AjroudSoftwares\AdminBundle\Datagrid\ListQuery;
use AjroudSoftwares\AdminBundle\Editing\EditSessions;
use AjroudSoftwares\AdminBundle\Editing\OpenForms;
use AjroudSoftwares\AdminBundle\Form\CrudFormFactory;
use AjroudSoftwares\AdminBundle\Form\FormValues;
use AjroudSoftwares\AdminBundle\Form\TranslationFields;
use AjroudSoftwares\AdminBundle\Resource\AdminResource;
use AjroudSoftwares\AdminBundle\Resource\ResourceRegistry;
use AjroudSoftwares\AdminBundle\Twig\ValueFormatter;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;

/**
 * Called by an open form (admin.js): "still here", with what was typed, or "left". Never touches the record.
 *
 * @internal
 */
final readonly class EditingController
{
    public const string CSRF_ID = 'ajroud_admin_editing';
    private const int MAX_BYTES = 2_000_000;

    public function __construct(
        private ResourceRegistry $registry,
        private ListQuery $lists,
        private CrudFormFactory $forms,
        private TranslationFields $translations,
        private OpenForms $open,
        private AuthorizationCheckerInterface $authorization,
        private TokenStorageInterface $tokens,
        private CsrfTokenManagerInterface $csrf,
        private UrlGeneratorInterface $urls,
        private ValueFormatter $formatter,
    ) {
    }

    public function __invoke(Request $request, string $_admin, string $id = ''): Response
    {
        $this->translations->prepare();
        $resource = $this->registry->get($_admin);
        $action = $id === '' ? Action::New : Action::Edit;
        if (!$this->authorization->isGranted($resource->metadata->attribute($action))) {
            throw new AccessDeniedException(\sprintf('Editing records of admin "%s" denied.', $_admin));
        }
        if (!$this->csrf->isTokenValid(new CsrfToken(self::CSRF_ID, $request->request->getString('_token')))) {
            throw new AccessDeniedException('Invalid CSRF token.');
        }
        $rules = $resource->config->getSafeEditing() ?? throw new NotFoundHttpException(\sprintf('Admin "%s" does not call $config->safeEditing().', $_admin));
        $record = $id === ''
            ? $resource->admin->createEntity($resource->metadata->entity)
            : ($this->lists->find($resource, $id) ?? throw new NotFoundHttpException(\sprintf('No "%s" record "%s" in this admin.', $_admin, $id)));
        $user = $this->tokens->getToken()?->getUserIdentifier() ?? '';

        if ($request->request->has('discard')) {
            $this->open->forget($_admin, $id, $user);

            return new RedirectResponse($this->urls->generate($resource->metadata->routeName($action), $id === '' ? [] : ['id' => $id]));
        }
        if ($request->request->has('left')) {
            $this->open->left($_admin, $id, $user);

            return new Response(status: Response::HTTP_NO_CONTENT);
        }
        $values = $rules->autosave ? $this->values($request, $resource, $record, $id === '') : [];
        if ($values !== []) {
            $this->open->keep($_admin, $id, $user, $values, $request->request->getString(EditSessions::VERSION) ?: null);
        } else {
            $this->open->seen($_admin, $id, $user);
        }

        return new JsonResponse(['saved' => $values !== [] ? $this->formatter->date(new \DateTimeImmutable(), true) : null, 'others' => $this->open->others($_admin, $id, $user)]);
    }

    /** @return array<string, mixed> only what the form has, without passwords and files */
    private function values(Request $request, AdminResource $resource, object $record, bool $creating): array
    {
        $form = $this->forms->create($resource, $record, $creating, csrf: false);
        $sent = $request->request->all($form->getName());
        $values = [];
        foreach ($sent !== [] ? $form->all() : [] as $input => $child) {
            if (!FormValues::isSecret($child) && !FormValues::isFile($child)) {
                $values[(string) $input] = FormValues::plain($sent[$input] ?? null);
            }
        }

        return \strlen(json_encode($values, \JSON_THROW_ON_ERROR | \JSON_INVALID_UTF8_SUBSTITUTE)) <= self::MAX_BYTES ? $values : [];
    }
}
