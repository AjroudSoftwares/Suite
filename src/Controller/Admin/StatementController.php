<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\AbstractProspect;
use App\Entity\Client;
use App\Entity\Prospect;
use App\Service\Billing\ClientStatement;
use App\Service\Billing\StatementSender;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\LocaleAwareInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * A client's statement of account (ClientStatement) as a printable page, like a document: the browser's print dialog
 * makes the PDF. In the client's language by default (?lang= to change it), this year unless ?from= and ?to= say otherwise.
 * *Email to the client* sends the same page as a signed link (StatementSender).
 */
#[IsGranted('ADMIN_INVOICE_INDEX')]
final class StatementController extends AbstractController
{
    public const string CSRF_TOKEN_ID = 'statement_send';

    /** @var list<string> */
    private readonly array $locales;

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly StatementSender $sender,
        #[Autowire('%app.locales%')] string $locales,
    ) {
        $this->locales = explode('|', $locales);
    }

    #[Route(path: '/admin/statement/{type}/{id}', name: 'admin_statement', requirements: ['type' => 'client|prospect', 'id' => '\d+'], methods: ['GET'])]
    public function show(string $type, int $id, Request $request, ClientStatement $statement, TranslatorInterface $translator): Response
    {
        $client = $this->client($type, $id);
        [$from, $to] = ClientStatement::period($request->query->getString('from'), $request->query->getString('to'));
        $lang = $this->lang($client, $request->query->getString('lang'), $request->getLocale());
        $request->setLocale($lang);
        if ($translator instanceof LocaleAwareInterface) {
            $translator->setLocale($lang);
        }
        $response = $this->render('admin/documents/statement.html.twig', [
            'client' => $client,
            'type' => $type,
            'from' => $from,
            'to' => $to,
            'lang' => $lang,
            'locales' => $this->locales,
            'recipient' => $this->sender->recipient($client),
            'statements' => $statement->of($client, $from, $to->modify('+1 day')),
        ]);
        $response->headers->set('X-Robots-Tag', 'noindex');

        return $response;
    }

    #[Route(path: '/admin/statement/{type}/{id}/send', name: 'admin_statement_send', requirements: ['type' => 'client|prospect', 'id' => '\d+'], methods: ['POST'])]
    public function send(string $type, int $id, Request $request, TranslatorInterface $translator): Response
    {
        $client = $this->client($type, $id);
        if (!$this->isCsrfTokenValid(self::CSRF_TOKEN_ID, $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException();
        }
        [$from, $to] = ClientStatement::period($request->request->getString('from'), $request->request->getString('to'));
        $lang = $this->lang($client, $request->request->getString('lang'), $request->getLocale());
        if ($this->sender->send($client, $from, $to, $lang)) {
            $this->addFlash('success', $translator->trans('admin.statement.sent', ['%email%' => (string) $this->sender->recipient($client)]));
        } else {
            $this->addFlash('danger', $this->sender->recipient($client) === null ? 'admin.statement.no_email' : 'admin.statement.not_sent');
        }

        return $this->redirectToRoute('admin_statement', ['type' => $type, 'id' => $id, 'from' => $from->format('Y-m-d'), 'to' => $to->format('Y-m-d'), 'lang' => $lang]);
    }

    private function client(string $type, int $id): AbstractProspect
    {
        $client = $this->em->find($type === 'client' ? Client::class : Prospect::class, $id);
        if (!$client instanceof AbstractProspect) {
            throw $this->createNotFoundException();
        }
        $this->denyAccessUnlessGranted('ADMIN_' . strtoupper($type) . '_DETAIL', $client);

        return $client;
    }

    /** The language asked for, else the client's, else the admin's. */
    private function lang(AbstractProspect $client, string $asked, string $fallback): string
    {
        if (\in_array($asked, $this->locales, true)) {
            return $asked;
        }

        return \in_array($client->getLanguage(), $this->locales, true) ? (string) $client->getLanguage() : $fallback;
    }
}
