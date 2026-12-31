<?php

declare(strict_types=1);

namespace App\Controller\Admin\Custom;

use App\Entity\AbstractProspect;
use App\Entity\Client;
use App\Service\Crm\Duplicates;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** Clients and prospects entered twice (Duplicates): side by side, one is kept, the ticked others are merged into it. */
#[IsGranted('ROLE_ADMIN')]
final class DuplicatesController extends AbstractController
{
    private const string CSRF_TOKEN_ID = 'duplicates';
    private const int SHOWN = 50;

    #[Route(path: '/admin/duplicates', name: 'admin_duplicates', methods: ['GET'])]
    public function index(Duplicates $duplicates): Response
    {
        $groups = $duplicates->groups();
        $shown = \array_slice($groups, 0, self::SHOWN);
        $types = [];
        foreach ($shown as $group) {
            foreach ($group['records'] as $record) {
                $types[(int) $record->getId()] = $record instanceof Client ? 'client' : 'prospect';
            }
        }

        return $this->render('admin/duplicates/index.html.twig', ['groups' => $shown, 'types' => $types, 'total' => \count($groups), 'csrf_token_id' => self::CSRF_TOKEN_ID]);
    }

    #[Route(path: '/admin/duplicates/merge', name: 'admin_duplicates_merge', methods: ['POST'])]
    public function merge(Request $request, Duplicates $duplicates, EntityManagerInterface $em): RedirectResponse
    {
        if (!$this->isCsrfTokenValid(self::CSRF_TOKEN_ID, $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }
        $kept = $em->find(AbstractProspect::class, $request->request->getInt('keep'));
        $merged = 0;
        foreach ($request->request->all('merge') as $id) {
            $removed = is_numeric($id) ? $em->find(AbstractProspect::class, (int) $id) : null;
            if ($kept !== null && $removed !== null && $removed->getId() !== $kept->getId()) {
                $kept = $duplicates->merge($kept, $removed);
                ++$merged;
            }
        }
        if ($kept === null || $merged === 0) {
            $this->addFlash('warning', 'admin.duplicates.nothing');

            return $this->redirectToRoute('admin_duplicates');
        }
        $this->addFlash('success', 'admin.duplicates.done');

        return $this->redirectToRoute('ajroud_admin_' . ($kept instanceof Client ? 'client' : 'prospect') . '_detail', ['id' => $kept->getId()]);
    }
}
