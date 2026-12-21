<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\PurchaseOrder;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** A purchase order as a printable page, for the supplier: the browser's print dialog makes the PDF. */
#[IsGranted('ADMIN_PURCHASE_ORDER_DETAIL')]
final class PurchaseOrderController extends AbstractController
{
    #[Route(path: '/admin/purchase-orders/{id}/print', name: 'admin_purchase_order_print', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function print(PurchaseOrder $order): Response
    {
        return $this->render('admin/documents/purchase_order.html.twig', ['order' => $order]);
    }
}
