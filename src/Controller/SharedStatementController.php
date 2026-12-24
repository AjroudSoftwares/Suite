<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\AbstractProspect;
use App\Service\Billing\ClientStatement;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\UriSigner;
use Symfony\Component\Routing\Attribute\Route;

/**
 * A client's statement of account opened from the email sent by the admin (StatementSender). Like a shared document,
 * the signed URL (client, period, expiry) is the only credential: no login, no session, not cached, never indexed.
 */
final class SharedStatementController extends AbstractController
{
    #[Route(path: '/{_locale}/statement/{id}', name: 'shared_statement', requirements: ['_locale' => '%app.locales%', 'id' => '\d+'], methods: ['GET'])]
    public function __invoke(int $id, Request $request, UriSigner $signer, EntityManagerInterface $em, ClientStatement $statement): Response
    {
        $client = $signer->checkRequest($request) ? $em->find(AbstractProspect::class, $id) : null;
        if (!$client instanceof AbstractProspect) {
            $response = $this->render('documents/expired.html.twig', [], new Response(status: Response::HTTP_FORBIDDEN));
        } else {
            [$from, $to] = ClientStatement::period($request->query->getString('from'), $request->query->getString('to'));
            $response = $this->render('admin/documents/statement.html.twig', [
                'client' => $client,
                'shared' => true,
                'from' => $from,
                'to' => $to,
                'lang' => $request->getLocale(),
                'statements' => $statement->of($client, $from, $to->modify('+1 day')),
            ]);
        }
        $response->headers->set('X-Robots-Tag', 'noindex');

        return $response;
    }
}
