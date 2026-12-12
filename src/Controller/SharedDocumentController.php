<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\AbstractQuote;
use App\Event\DocumentPageEvent;
use Doctrine\ORM\EntityManagerInterface;
use Psr\EventDispatcher\EventDispatcherInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\UriSigner;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Uid\Ulid;

/**
 * A quote or an invoice opened from the email sent by the admin (DocumentSender). The signed URL is the only
 * credential: no login, no session. Not cached (not in PublicCacheSubscriber), never indexed.
 * Actions on the page (accepting a quote: billing-pro module) come from DocumentPageEvent listeners.
 */
#[Route(path: '/{_locale}/document/{id}', requirements: ['_locale' => '%app.locales%', 'id' => '[0-9A-HJKMNP-TV-Z]{26}'])]
final class SharedDocumentController extends AbstractController
{
    public function __construct(private readonly UriSigner $signer, private readonly EntityManagerInterface $entityManager)
    {
    }

    #[Route(path: '', name: 'shared_document', methods: ['GET'])]
    public function show(string $id, Request $request, EventDispatcherInterface $dispatcher): Response
    {
        $document = $this->signer->checkRequest($request) && Ulid::isValid($id) ? $this->entityManager->find(AbstractQuote::class, Ulid::fromString($id)) : null;
        if ($document === null) {
            return $this->noindex($this->render('documents/expired.html.twig', [], new Response(status: Response::HTTP_FORBIDDEN)));
        }
        $dispatcher->dispatch($event = new DocumentPageEvent($document, $request->getLocale(), $request->getUri(), DocumentPageEvent::VIA_LINK));

        return $this->noindex($this->render('admin/documents/document.html.twig', [
            'document' => $document,
            'acceptUrl' => $event->acceptUrl(),
        ]));
    }

    private function noindex(Response $response): Response
    {
        $response->headers->set('X-Robots-Tag', 'noindex');

        return $response;
    }
}
