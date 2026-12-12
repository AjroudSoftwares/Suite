<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use AjroudSoftwares\AdminBundle\Http\AdminResponse;
use AjroudSoftwares\AdminBundle\Routing\AdminUrls;
use App\Service\ServiceCsv;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Services as CSV (id + title and description per language), for bulk translation. Buttons on the services list
 * (templates/backoffice/service/crud/index.html.twig); the import page also opens in the admin's dialog.
 */
#[IsGranted('ROLE_ADMIN')]
#[Route(path: '/admin/services-csv')]
final class ServiceCsvController extends AbstractController
{
    public const string CSRF_TOKEN_ID = 'service_csv';

    public function __construct(private readonly ServiceCsv $csv)
    {
    }

    #[Route(path: '/export', name: 'admin_service_csv_export', methods: ['GET'])]
    public function export(): Response
    {
        $csv = $this->csv;

        return new StreamedResponse(static function () use ($csv): void {
            $csv->export(fopen('php://output', 'wb') ?: throw new \RuntimeException('Cannot write the response.'));
        }, headers: [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="services.csv"',
        ]);
    }

    #[Route(path: '/import', name: 'admin_service_csv_import', methods: ['GET', 'POST'])]
    public function import(Request $request, AdminUrls $urls, TranslatorInterface $translator): Response
    {
        if (!$request->isMethod(Request::METHOD_POST)) {
            return $this->render('admin/service_csv/import.html.twig');
        }
        if (!$this->isCsrfTokenValid(self::CSRF_TOKEN_ID, $request->request->getString('_token'))) {
            throw new AccessDeniedHttpException('Invalid CSRF token.');
        }
        $file = $request->files->get('csv_file');
        if (!$file instanceof UploadedFile || !$file->isValid()) {
            return $this->render('admin/service_csv/import.html.twig', ['error' => true], new Response(status: Response::HTTP_UNPROCESSABLE_ENTITY));
        }

        ['created' => $created, 'updated' => $updated, 'skipped' => $skipped] = $this->csv->import($file->getPathname());
        $this->addFlash('success', $translator->trans('admin.service_csv.imported', ['%created%' => $created, '%updated%' => $updated]));
        if ($skipped > 0) {
            $this->addFlash('warning', $translator->trans('admin.service_csv.skipped', ['%count%' => $skipped]));
        }

        return AdminResponse::done($request, $urls->generate('service'));
    }
}
