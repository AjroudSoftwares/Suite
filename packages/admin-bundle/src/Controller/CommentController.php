<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Controller;

use AjroudSoftwares\AdminBundle\Comment\CommentAccess;
use AjroudSoftwares\AdminBundle\Comment\Comments;
use AjroudSoftwares\AdminBundle\Config\Action;
use AjroudSoftwares\AdminBundle\Datagrid\ListQuery;
use AjroudSoftwares\AdminBundle\Form\TranslationFields;
use AjroudSoftwares\AdminBundle\Resource\ResourceRegistry;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;

/**
 * The forms of the comments card: add, answer, resolve, open again, delete.
 *
 * @internal
 */
final readonly class CommentController
{
    public const string CSRF_ID = 'ajroud_admin_comments';

    public function __construct(
        private ResourceRegistry $registry,
        private ListQuery $lists,
        private Comments $comments,
        private CommentAccess $access,
        private TranslationFields $translations,
        private CsrfTokenManagerInterface $csrf,
        private UrlGeneratorInterface $urls,
    ) {
    }

    public function __invoke(Request $request, string $_admin, string $id): Response
    {
        $this->translations->prepare();
        $resource = $this->registry->get($_admin);
        if (!$resource->config->hasComments()) {
            throw new NotFoundHttpException(\sprintf('Admin "%s" does not call $config->comments().', $_admin));
        }
        if (!$this->access->isGranted($resource) || !$this->csrf->isTokenValid(new CsrfToken(self::CSRF_ID, $request->request->getString('_token')))) {
            throw new AccessDeniedException(\sprintf('Commenting on records of admin "%s" denied.', $_admin));
        }
        $record = $this->lists->find($resource, $id) ?? throw new NotFoundHttpException(\sprintf('No "%s" record "%s" in this admin.', $_admin, $id));
        $data = $request->request;
        $number = $data->getInt('comment');
        $comment = $number !== 0 ? $this->comments->find($resource, $record, $number) ?? throw new NotFoundHttpException('No such comment.') : null;
        $do = $data->getString('do');
        if ($comment !== null && $do !== '') {
            match (true) {
                $do === 'delete' && $this->comments->mayDelete($comment) => $this->comments->delete($comment),
                \in_array($do, ['resolve', 'reopen'], true) && $comment->thread === null => $this->comments->resolve($comment, $do === 'resolve'),
                default => throw new AccessDeniedException('Only the author deletes a comment.'),
            };
        } else {
            try {
                $this->comments->add($resource, $record, $data->getString('text'), $data->getString('field') ?: null, $data->getString('passage') ?: null, $comment);
            } catch (\InvalidArgumentException $e) {
                throw new BadRequestHttpException($e->getMessage(), $e);
            }
        }

        return new RedirectResponse($this->urls->generate($resource->metadata->routeName(Action::Detail), ['id' => $id]) . '#admin-comments');
    }
}
