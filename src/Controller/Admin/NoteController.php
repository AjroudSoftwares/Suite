<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\Note;
use App\Service\Notes;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** Notes on a record's page (templates/backoffice/_notes.html.twig): add, delete. */
#[IsGranted('ROLE_USER')]
#[Route(path: '/admin/notes', name: 'admin_note_')]
final class NoteController extends AbstractController
{
    public const string CSRF_TOKEN_ID = 'admin_notes';

    public function __construct(private readonly Notes $notes)
    {
    }

    #[Route(path: '/{type}/{record}', name: 'add', requirements: ['type' => '[a-z][a-z_]*', 'record' => '[0-9A-Za-z-]+'], methods: ['POST'])]
    public function add(string $type, string $record, Request $request): Response
    {
        $this->assertValidCsrf($request);
        if (!$this->notes->isAllowed($type, change: true)) {
            throw $this->createAccessDeniedException();
        }
        $entity = $this->notes->record($type, $record) ?? throw $this->createNotFoundException('No such record.');
        $text = trim($request->request->getString('text'));
        if ($text !== '') {
            $this->notes->add($entity, mb_substr($text, 0, 10000));
            $this->addFlash('success', 'admin.notes.added');
        }

        return $this->back($request);
    }

    #[Route(path: '/{id}/delete', name: 'delete', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function delete(Note $note, Request $request): Response
    {
        $this->assertValidCsrf($request);
        if (!$this->notes->canDelete($note)) {
            throw $this->createAccessDeniedException();
        }
        $this->notes->delete($note);
        $this->addFlash('success', 'admin.notes.deleted');

        return $this->back($request);
    }

    /** The record's page, as posted by its form; only a path of this site. */
    private function back(Request $request): Response
    {
        $back = $request->request->getString('back');

        return $this->redirect(preg_match('#^/(?![/\\\\])#', $back) === 1 ? $back : '/admin');
    }

    private function assertValidCsrf(Request $request): void
    {
        if (!$this->isCsrfTokenValid(self::CSRF_TOKEN_ID, $request->request->getString('_token'))) {
            throw new AccessDeniedHttpException('Invalid CSRF token.');
        }
    }
}
