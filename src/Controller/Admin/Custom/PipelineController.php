<?php

declare(strict_types=1);

namespace App\Controller\Admin\Custom;

use App\Entity\Deal;
use App\Service\Crm\DealStages;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * The sales pipeline as a board: open deals in their stage columns, won and lost ones of the last 90 days, totals and
 * weighted amounts per stage and currency; a deal moves to the previous or next stage with one click (POST + CSRF).
 */
#[IsGranted('ADMIN_DEAL_INDEX')]
final class PipelineController extends AbstractController
{
    public const string CSRF_TOKEN_ID = 'pipeline';

    #[Route(path: '/admin/pipeline', name: 'admin_pipeline', methods: ['GET'])]
    public function index(EntityManagerInterface $em, DealStages $stages): Response
    {
        /** @var list<Deal> $deals */
        $deals = $em->createQuery('SELECT d, p FROM ' . Deal::class . ' d LEFT JOIN d.prospect p WHERE d.closedAt IS NULL OR d.closedAt >= :since ORDER BY d.expectedClose ASC, d.id ASC')
            ->setParameter('since', new \DateTimeImmutable('-90 days'))
            ->getResult();
        /** @var array<string, list<Deal>> $cards */
        $cards = [];
        /** @var array<string, array<string, array{amount: float, weighted: float}>> $totals */
        $totals = [];
        foreach ($deals as $deal) {
            [$stage, $currency] = [$deal->getStage(), $deal->getCurrency()];
            $cards[$stage][] = $deal;
            $total = $totals[$stage][$currency] ?? ['amount' => 0.0, 'weighted' => 0.0];
            $totals[$stage][$currency] = ['amount' => $total['amount'] + ($deal->getAmount() ?? 0), 'weighted' => $total['weighted'] + $deal->getWeightedAmount()];
        }
        $columns = [];
        foreach ($stages->codes() as $stage) {
            $columns[$stage] = ['deals' => $cards[$stage] ?? [], 'totals' => $totals[$stage] ?? []];
        }

        return $this->render('admin/pipeline/index.html.twig', ['columns' => $columns, 'stages' => $stages->codes(), 'labels' => $stages->labels(), 'csrf_token_id' => self::CSRF_TOKEN_ID]);
    }

    #[Route(path: '/admin/pipeline/{id}/move', name: 'admin_pipeline_move', methods: ['POST'], requirements: ['id' => '\d+'])]
    #[IsGranted('ADMIN_DEAL_EDIT')]
    public function move(Deal $deal, Request $request, EntityManagerInterface $em, DealStages $stages): RedirectResponse
    {
        $stage = $request->request->getString('stage');
        if ($this->isCsrfTokenValid(self::CSRF_TOKEN_ID, $request->request->getString('_token')) && \in_array($stage, $stages->codes(), true)) {
            $deal->setStage($stage);
            $em->flush();
        }

        return $this->redirectToRoute('admin_pipeline', ['_fragment' => 'deal-' . $deal->getId()]);
    }
}
