<?php

declare(strict_types=1);

namespace App\Controller\Admin\Custom;

use App\Controller\Admin\Custom\SettingsController;
use App\Licence\LicenceCheckIn;
use App\Licence\LicenceStatus;
use App\Suite;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use App\Module\Modules;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** Paramètres → Licence: edition, installed modules, what the licence key (SUITE_LICENCE) covers, the licence server's last answer. */
#[IsGranted('ROLE_ADMIN')]
final class LicenceController extends AbstractController
{
    #[Route(path: '/admin/settings/licence', name: 'admin_licence', methods: ['GET'])]
    public function __invoke(Modules $modules, LicenceStatus $status, LicenceCheckIn $checkIn): Response
    {
        return $this->render('admin/licence/index.html.twig', [
            'edition' => $modules->edition(),
            'modules' => $modules->all(),
            'licence' => $status->licence(),
            'error' => $status->error(),
            'has_key' => $status->hasKey(),
            'unlicensed' => $status->unlicensedModules(),
            'file' => LicenceStatus::FILE,
            'revoked' => $status->isRevoked(),
            'answer' => $status->serverAnswer(),
            'check_enabled' => $checkIn->isEnabled(),
            'version' => Suite::VERSION,
            'newer' => $checkIn->newerRelease(),
            'repository' => $checkIn->repositoryUrl(),
        ]);
    }

    #[Route(path: '/admin/settings/licence/check', name: 'admin_licence_check', methods: ['POST'])]
    public function check(Request $request, LicenceCheckIn $checkIn): RedirectResponse
    {
        if ($this->isCsrfTokenValid(SettingsController::CSRF_TOKEN_ID, $request->request->getString('_token')) && $checkIn->isEnabled()) {
            $checkIn->run();
        }

        return $this->redirectToRoute('admin_licence');
    }
}
