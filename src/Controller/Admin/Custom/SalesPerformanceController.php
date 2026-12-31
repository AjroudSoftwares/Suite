<?php

declare(strict_types=1);

namespace App\Controller\Admin\Custom;

use App\Accounting\VatSummary;
use App\Service\Crm\SalesPerformance;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** Sales performance (SalesPerformance): the forecast of open deals, and the results of a period, this year by default. */
#[IsGranted('ADMIN_DEAL_INDEX')]
final class SalesPerformanceController extends AbstractController
{
    #[Route(path: '/admin/pipeline/performance', name: 'admin_sales_performance', methods: ['GET'])]
    public function __invoke(Request $request, SalesPerformance $performance): Response
    {
        $value = $request->query->getString('period');
        $period = VatSummary::period($value !== '' ? $value : date('Y'));
        $choices = VatSummary::choices();

        return $this->render('admin/pipeline/performance.html.twig', [
            'period' => $period,
            'choices' => \in_array($period['value'], $choices, true) ? $choices : [$period['value'], ...$choices],
            'closed' => $performance->closed($period['from'], $period['to']),
            'forecast' => $performance->forecast(),
        ]);
    }
}
