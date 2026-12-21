<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\Attachment;
use App\Service\Attachments;
use App\Storage\PrivateFileResponse;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

/** Files kept with a record: who may open the record's page opens them, who may change it adds and deletes them. */
#[IsGranted('ROLE_USER')]
#[Route(path: '/admin/attachments', name: 'admin_attachment_')]
final class AttachmentController extends AbstractController
{
    public const string CSRF_TOKEN_ID = 'admin_attachments';

    public function __construct(private readonly Attachments $attachments, private readonly TranslatorInterface $translator)
    {
    }

    #[Route(path: '/{type}/{record}', name: 'add', requirements: ['type' => '[a-z][a-z_]*', 'record' => '[0-9A-Za-z-]+'], methods: ['POST'])]
    public function add(string $type, string $record, Request $request): Response
    {
        $this->assertValidCsrf($request);
        $this->assertAllowed($type, change: true);
        $entity = $this->attachments->record($type, $record) ?? throw $this->createNotFoundException('No such record.');
        $files = array_filter($request->files->all('files'), static fn (mixed $file): bool => $file instanceof UploadedFile);
        $added = 0;
        foreach ($files as $file) {
            if ($file->isValid() && $file->getSize() <= Attachments::MAX_BYTES) {
                $this->attachments->add($entity, $file);
                ++$added;
            } else {
                $this->addFlash('danger', $this->translator->trans('admin.attachments.too_big', ['%name%' => $file->getClientOriginalName(), '%size%' => Attachments::MAX_BYTES / 1024 / 1024]));
            }
        }
        if ($added > 0) {
            $this->addFlash('success', 'admin.attachments.added');
        }

        return $this->back($request);
    }

    #[Route(path: '/{id}', name: 'open', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function open(Attachment $attachment): Response
    {
        $this->assertAllowed($attachment->getRecordType());
        $stream = $this->attachments->read($attachment) ?? throw $this->createNotFoundException('File not found.');

        return new PrivateFileResponse($stream, $attachment->getName(), $attachment->getMimeType());
    }

    #[Route(path: '/{id}/delete', name: 'delete', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function delete(Attachment $attachment, Request $request): Response
    {
        $this->assertValidCsrf($request);
        $this->assertAllowed($attachment->getRecordType(), change: true);
        $this->attachments->delete($attachment);
        $this->addFlash('success', 'admin.attachments.deleted');

        return $this->back($request);
    }

    private function assertAllowed(string $type, bool $change = false): void
    {
        if (!$this->attachments->isAllowed($type, $change)) {
            throw $this->createAccessDeniedException();
        }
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
