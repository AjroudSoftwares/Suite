<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\DeliveryNote;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** A delivery note as a printable page, without prices, for the client to sign on delivery. */
#[IsGranted('ADMIN_DELIVERY_NOTE_DETAIL')]
final class DeliveryNoteController extends AbstractController
{
    #[Route(path: '/admin/delivery-notes/{id}/print', name: 'admin_delivery_note_print', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function print(DeliveryNote $note): Response
    {
        $response = $this->render('admin/documents/delivery_note.html.twig', ['note' => $note]);
        $response->headers->set('X-Robots-Tag', 'noindex');

        return $response;
    }
}
