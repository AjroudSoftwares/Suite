<?php

declare(strict_types=1);

namespace App\Controller\Admin\Custom;

use App\Command\MigrateCommand;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Paramètres → Migrations: shows the pending database migrations and runs them (app:migrate) as the PHP-FPM user,
 * so no root-owned file is ever created. Replaces running migrations over SSH.
 */
#[IsGranted('ROLE_ADMIN')]
#[Route(path: '/admin/settings/migrations', name: 'admin_migrations')]
final class MigrationsController extends AbstractController
{
    public const CSRF_TOKEN_ID = 'admin_migrations';

    public function __construct(private readonly MigrateCommand $migrate, private readonly LoggerInterface $logger)
    {
    }

    #[Route(path: '', name: '', methods: ['GET'])]
    public function index(): Response
    {
        return $this->render('admin/migrations/index.html.twig', ['pending' => $this->migrate->pending(), 'output' => null]);
    }

    #[Route(path: '/run', name: '_run', methods: ['POST'])]
    public function run(Request $request): Response
    {
        if (!$this->isCsrfTokenValid(self::CSRF_TOKEN_ID, $request->request->getString('_token'))) {
            throw new AccessDeniedHttpException('Invalid CSRF token.');
        }
        set_time_limit(300);
        $output = new BufferedOutput();
        $status = ($this->migrate)(new SymfonyStyle(new ArrayInput([]), $output));
        $this->logger->notice('Migrations run from the admin', ['user' => $this->getUser()?->getUserIdentifier(), 'success' => $status === Command::SUCCESS]);

        return $this->render('admin/migrations/index.html.twig', [
            'pending' => $this->migrate->pending(),
            'output' => trim($output->fetch()),
            'success' => $status === Command::SUCCESS,
        ]);
    }
}
