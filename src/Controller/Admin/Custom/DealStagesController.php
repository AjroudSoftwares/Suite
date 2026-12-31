<?php

declare(strict_types=1);

namespace App\Controller\Admin\Custom;

use App\Service\Crm\DealStages;
use Doctrine\DBAL\Exception\TableNotFoundException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

/** Paramètres → Deal stages: name, usual chance of winning and order of the open stages (DealStages). */
#[IsGranted('ROLE_ADMIN')]
final class DealStagesController extends AbstractController
{
    private const string CSRF_ID = 'deal_stages';

    #[Route(path: '/admin/settings/stages', name: 'admin_deal_stages', methods: ['GET', 'POST'])]
    public function __invoke(Request $request, DealStages $stages, TranslatorInterface $translator): Response
    {
        $rows = [];
        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid(self::CSRF_ID, $request->request->getString('_token'))) {
                throw $this->createAccessDeniedException('Invalid CSRF token.');
            }
            foreach ($request->request->all('stages') as $row) {
                $row = \is_array($row) ? array_map(static fn (mixed $value): string => \is_scalar($value) ? trim((string) $value) : '', $row) : [];
                $code = $row['code'] ?? '';
                if (isset($row['delete']) || $code === '' && ($row['label'] ?? '') === '') {
                    continue;
                }
                $rows[] = ['code' => $code, 'label' => $row['label'] ?? '', 'probability' => (int) ($row['probability'] ?? 0), 'position' => (int) ($row['position'] ?? 0)];
            }
            usort($rows, static fn (array $a, array $b): int => $a['position'] <=> $b['position']);
            try {
                $problem = $stages->save($rows);
            } catch (TableNotFoundException) {
                $problem = 'admin.deal_stage.migrate';
            }
            if ($problem === null) {
                $this->addFlash('success', 'admin.deal_stage.saved');

                return $this->redirectToRoute('admin_deal_stages');
            }
            $this->addFlash('danger', $problem);
        }
        $open = [];
        foreach (array_diff_key($stages->all(), array_flip(DealStages::CLOSED)) as $code => $stage) {
            $open[] = ['code' => (string) $code, 'label' => $translator->trans($stage['label']), 'probability' => $stage['probability']];
        }

        return $this->render('admin/pipeline/stages.html.twig', [
            'rows' => $rows ?: $open,
            'usage' => $stages->usage(),
            'max' => DealStages::MAX,
            'token_id' => self::CSRF_ID,
        ], new Response(status: $request->isMethod('POST') ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }
}
