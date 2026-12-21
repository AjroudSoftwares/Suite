<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\AbstractQuote;
use App\Entity\CreditNote;
use App\Entity\Invoice;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Uid\Ulid;

/**
 * A quote or an invoice as a printable page: the browser's print dialog ("Save as PDF") makes the PDF.
 * The page title is the suggested file name. Sending it is the Send action of the quote and invoice admins.
 */
#[Route(path: '/admin/documents/{id}', requirements: ['id' => '[0-9A-Za-z-]{26,36}'])]
final class DocumentController extends AbstractController
{
    public function __construct(private readonly EntityManagerInterface $entityManager)
    {
    }

    #[Route(path: '', name: 'admin_document', methods: ['GET'])]
    public function show(string $id): Response
    {
        $response = $this->render('admin/documents/document.html.twig', ['document' => $this->find($id)]);
        $response->headers->set('X-Robots-Tag', 'noindex');

        return $response;
    }

    private function find(string $id): AbstractQuote
    {
        $document = Ulid::isValid($id) || preg_match('/^[0-9a-f-]{36}$/i', $id)
            ? $this->entityManager->find(AbstractQuote::class, Ulid::fromString($id))
            : null;
        if ($document === null) {
            throw $this->createNotFoundException();
        }
        $this->denyAccessUnlessGranted(match (true) {
            $document instanceof Invoice => 'ADMIN_INVOICE_DETAIL',
            $document instanceof CreditNote => 'ADMIN_CREDIT_NOTE_DETAIL',
            default => 'ADMIN_QUOTE_DETAIL',
        });

        return $document;
    }
}
