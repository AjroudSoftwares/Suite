<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\PurchaseOrder;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\UriSigner;
use Symfony\Component\Routing\Attribute\Route;

/**
 * A purchase order opened by the supplier from the email (PurchaseOrderSender). The signed URL is the only credential:
 * no login, no session. Not cached (not in PublicCacheSubscriber), never indexed.
 */
final class SharedPurchaseOrderController extends AbstractController
{
    #[Route(path: '/{_locale}/purchase-order/{id}', name: 'shared_purchase_order', requirements: ['_locale' => '%app.locales%', 'id' => '\d{1,18}'], methods: ['GET'])]
    public function show(int $id, Request $request, UriSigner $signer, EntityManagerInterface $em): Response
    {
        $order = $signer->checkRequest($request) ? $em->find(PurchaseOrder::class, $id) : null;
        $response = $order === null
            ? $this->render('documents/expired.html.twig', [], new Response(status: Response::HTTP_FORBIDDEN))
            : $this->render('admin/documents/purchase_order.html.twig', ['order' => $order]);
        $response->headers->set('X-Robots-Tag', 'noindex');

        return $response;
    }
}
