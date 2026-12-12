<?php

declare(strict_types=1);

namespace App\Controller\Admin\Custom;

use App\Service\UploadService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_ADMIN')]
#[Route(path: '/admin/settings', name: 'admin_file_manager')]
class SettingsController extends AbstractController
{
    public const CSRF_TOKEN_ID = 'admin_file_manager';

    public function __construct(private readonly UploadService $uploadService)
    {
    }

    #[Route(path: '/files', name: '_index', methods: ['GET'])]
    public function fileManager(): Response
    {
        $files = $this->uploadService->listFiles();
        return $this->render('admin/files/index.html.twig', ['files' => $files]);
    }

    /**
     * Files are served only to administrators.
     * Public sharing links were disabled on purpose; see docs/03-urgent-improvements.md.
     */
    #[Route(path: '/downloadFile/{name}', name: '_download', methods: ['GET'])]
    public function downloadFile(string $name): Response
    {
        $stream = $this->uploadService->readFile($name);
        $response = new StreamedResponse(static function () use ($stream): void {
            fpassthru($stream);
            fclose($stream);
        });
        $response->headers->set('Content-Type', 'application/octet-stream');
        $response->headers->set('Content-Disposition', HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, $name, 'file'));

        return $response;
    }

    #[Route(path: '/deleteFile/{name}', name: '_delete', methods: ['POST'])]
    public function deleteFile(string $name, Request $request): Response
    {
        $this->assertValidCsrf($request);
        $this->uploadService->deleteFile($name);
        $this->addFlash('success', 'admin.files.deleted');
        return $this->redirectToRoute('admin_file_manager_index');
    }

    #[Route(path: '/uploadFiles', name: '_upload', methods: ['POST'])]
    public function uploadFiles(Request $request): Response
    {
        $this->assertValidCsrf($request);
        set_time_limit(180);
        $files = $request->files->all('file');
        $this->uploadService->uploadFiles($files);
        $this->addFlash('success', 'admin.files.uploaded');
        return $this->redirectToRoute('admin_file_manager_index');
    }


    private function assertValidCsrf(Request $request): void
    {
        if (!$this->isCsrfTokenValid(self::CSRF_TOKEN_ID, $request->request->getString('_token'))) {
            throw new AccessDeniedHttpException('Invalid CSRF token.');
        }
    }
}
