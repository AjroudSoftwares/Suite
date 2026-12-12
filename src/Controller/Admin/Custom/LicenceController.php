<?php

declare(strict_types=1);

namespace App\Controller\Admin\Custom;

use App\Licence\LicenceStatus;
use App\Module\Modules;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** Paramètres → Licence: edition, installed modules and what the licence key (SUITE_LICENCE) covers. */
#[IsGranted('ROLE_ADMIN')]
final class LicenceController extends AbstractController
{
    #[Route(path: '/admin/settings/licence', name: 'admin_licence', methods: ['GET'])]
    public function __invoke(Modules $modules, LicenceStatus $status): Response
    {
        return $this->render('admin/licence/index.html.twig', [
            'edition' => $modules->edition(),
            'modules' => $modules->all(),
            'licence' => $status->licence(),
            'error' => $status->error(),
            'has_key' => $status->hasKey(),
            'unlicensed' => $status->unlicensedModules(),
            'file' => LicenceStatus::FILE,
        ]);
    }
}
