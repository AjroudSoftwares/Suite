<?php

declare(strict_types=1);

namespace App\Controller\Admin\Custom;

use App\Accounting\VatSummary;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** VAT of a month, quarter or year (VatSummary), to prepare the declaration with the accountant. */
#[IsGranted('ADMIN_EXPENSE_INDEX')]
final class VatController extends AbstractController
{
    #[Route(path: '/admin/vat', name: 'admin_vat', methods: ['GET'])]
    public function index(Request $request, VatSummary $vat): Response
    {
        $period = VatSummary::period($request->query->getString('period'));
        $choices = VatSummary::choices();

        return $this->render('admin/vat/index.html.twig', [
            'period' => $period,
            'choices' => \in_array($period['value'], $choices, true) ? $choices : [$period['value'], ...$choices],
            'summary' => $vat->between($period['from'], $period['to']),
        ]);
    }
}
