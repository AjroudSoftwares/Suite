<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\AbstractProspect;
use App\Entity\Client;
use App\Entity\Prospect;
use App\Service\Billing\ClientStatement;
use DateTimeImmutable;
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
 */
#[IsGranted('ADMIN_INVOICE_INDEX')]
final class StatementController extends AbstractController
{
    #[Route(path: '/admin/statement/{type}/{id}', name: 'admin_statement', requirements: ['type' => 'client|prospect', 'id' => '\d+'], methods: ['GET'])]
    public function __invoke(string $type, int $id, Request $request, EntityManagerInterface $em, ClientStatement $statement, TranslatorInterface $translator, #[Autowire('%app.locales%')] string $locales): Response
    {
        $client = $em->find($type === 'client' ? Client::class : Prospect::class, $id);
        if (!$client instanceof AbstractProspect) {
            throw $this->createNotFoundException();
        }
        $this->denyAccessUnlessGranted('ADMIN_' . strtoupper($type) . '_DETAIL', $client);
        $date = static fn (string $value): ?DateTimeImmutable => DateTimeImmutable::createFromFormat('!Y-m-d', $value) ?: null;
        $from = $date($request->query->getString('from')) ?? new DateTimeImmutable('first day of january this year midnight');
        $to = $date($request->query->getString('to')) ?? new DateTimeImmutable('today');
        if ($to < $from) {
            [$from, $to] = [$to, $from];
        }
        $locales = explode('|', $locales);
        $lang = $request->query->getString('lang');
        $lang = \in_array($lang, $locales, true) ? $lang : (\in_array($client->getLanguage(), $locales, true) ? (string) $client->getLanguage() : $request->getLocale());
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
            'locales' => $locales,
            'statements' => $statement->of($client, $from, $to->modify('+1 day')),
        ]);
        $response->headers->set('X-Robots-Tag', 'noindex');

        return $response;
    }
}
