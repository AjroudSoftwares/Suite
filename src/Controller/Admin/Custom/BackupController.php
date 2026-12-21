<?php

declare(strict_types=1);

namespace App\Controller\Admin\Custom;

use App\Backup\BrokenLinks;
use App\Backup\DatabaseBackup;
use App\Export\DataExport;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Paramètres → Sauvegardes: the local and off-site (Blob) database backups, "Back up now", and "Export everything"
 * (DataExport: database, every resource as JSON and CSV, uploads, in one zip). The nightly WebJob
 * (App_Data/jobs/triggered/db-backup) does the same through app:sqlite --backup --offsite.
 */
#[IsGranted('ROLE_ADMIN')]
#[Route(path: '/admin/settings/backups', name: 'admin_backups')]
final class BackupController extends AbstractController
{
    public const CSRF_TOKEN_ID = 'admin_backups';

    public function __construct(private readonly DatabaseBackup $backups, private readonly LoggerInterface $logger, private readonly DataExport $export, private readonly BrokenLinks $links)
    {
    }

    #[Route(path: '', name: '', methods: ['GET'])]
    public function index(): Response
    {
        return $this->page();
    }

    #[Route(path: '/run', name: '_run', methods: ['POST'])]
    public function run(Request $request): Response
    {
        if (!$this->isCsrfTokenValid(self::CSRF_TOKEN_ID, $request->request->getString('_token'))) {
            throw new AccessDeniedHttpException('Invalid CSRF token.');
        }
        set_time_limit(300);
        $result = ['success' => false, 'local' => null, 'offsite' => null, 'error' => null];
        try {
            $result['local'] = basename($this->backups->createLocal()['file']);
            if ($this->backups->isOffsiteConfigured()) {
                $result['offsite'] = $this->backups->uploadOffsite($this->localPath($result['local']))['name'];
            }
            $result['success'] = true;
        } catch (\Throwable $e) {
            $result['error'] = $e->getMessage();
        }
        $this->logger->notice('Database backup from the admin', ['user' => $this->getUser()?->getUserIdentifier()] + $result);

        return $this->page($result);
    }

    #[Route(path: '/export', name: '_export', methods: ['POST'])]
    public function export(Request $request): Response
    {
        if (!$this->isCsrfTokenValid(self::CSRF_TOKEN_ID, $request->request->getString('_token'))) {
            throw new AccessDeniedHttpException('Invalid CSRF token.');
        }
        set_time_limit(600);
        $user = $this->getUser()?->getUserIdentifier();
        $result = $this->export->create((string) tempnam(sys_get_temp_dir(), 'suite-export'));
        $this->logger->notice('Full export from the admin', ['user' => $user, 'records' => array_sum($result['resources']), 'uploads' => $result['uploads']]);

        return (new BinaryFileResponse($result['file']))
            ->setContentDisposition(ResponseHeaderBag::DISPOSITION_ATTACHMENT, 'suite-export-' . date('Y-m-d') . '.zip')
            ->deleteFileAfterSend();
    }

    /** @param array{success: bool, local: ?string, offsite: ?string, error: ?string}|null $result */
    private function page(?array $result = null): Response
    {
        $offsite = [];
        $offsiteError = null;
        if ($this->backups->isOffsiteConfigured()) {
            try {
                $offsite = $this->backups->offsiteBackups();
            } catch (\Throwable $e) {
                $offsiteError = $e->getMessage();
            }
        }

        return $this->render('admin/backups/index.html.twig', [
            'result' => $result,
            'database' => $this->backups->databasePath(),
            'available' => $this->backups->isOffsiteAvailable(),
            'configured' => $this->backups->isOffsiteConfigured(),
            'setting' => $this->backups->offsiteSetting(),
            'offsite' => $offsite,
            'offsite_error' => $offsiteError,
            'local' => $this->backups->localBackups(),
            'broken_links' => $this->links->find(),
        ]);
    }

    private function localPath(string $name): string
    {
        return \dirname((string) $this->backups->databasePath()) . '/backups/' . $name;
    }
}
