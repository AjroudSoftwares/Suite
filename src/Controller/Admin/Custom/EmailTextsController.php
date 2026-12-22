<?php

declare(strict_types=1);

namespace App\Controller\Admin\Custom;

use App\Service\Billing\EmailTexts;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Intl\Languages;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** Paramètres → Email texts: the subject and message of quote, invoice, reminder and purchase order emails, per language (EmailTexts). */
#[IsGranted('ROLE_ADMIN')]
final class EmailTextsController extends AbstractController
{
    private const string CSRF_ID = 'email_texts';

    #[Route(path: '/admin/settings/emails', name: 'admin_email_texts', methods: ['GET', 'POST'])]
    public function __invoke(Request $request, EmailTexts $texts, EntityManagerInterface $em, #[Autowire('%app.locales%')] string $locales): Response
    {
        $locales = explode('|', $locales);
        $locale = $request->query->getString('lang');
        $locale = \in_array($locale, $locales, true) ? $locale : $request->getLocale();
        $locale = \in_array($locale, $locales, true) ? $locale : $locales[0];
        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid(self::CSRF_ID, $request->request->getString('_token'))) {
                throw $this->createAccessDeniedException('Invalid CSRF token.');
            }
            $posted = $request->request->all('texts');
            foreach (EmailTexts::KINDS as $kind) {
                $values = \is_array($posted[$kind] ?? null) ? $posted[$kind] : [];
                $texts->save($locale, $kind, mb_substr(trim((string) ($values['subject'] ?? '')), 0, 255), (string) ($values['body'] ?? ''));
            }
            $em->flush();
            $this->addFlash('success', 'admin.email_texts.saved');

            return $this->redirectToRoute('admin_email_texts', ['lang' => $locale]);
        }
        $kinds = [];
        $written = $texts->of($locale);
        foreach (EmailTexts::KINDS as $kind) {
            $kinds[$kind] = [
                'subject' => ($written[$kind] ?? null)?->getSubject(),
                'body' => ($written[$kind] ?? null)?->getBody(),
                'default_subject' => $texts->default('subject', $kind, $locale),
                'default_body' => $texts->default('body', $kind, $locale),
            ];
        }

        return $this->render('admin/email_texts/index.html.twig', [
            'locale' => $locale,
            'languages' => array_combine($locales, array_map(static fn (string $l): string => Languages::getName($l, $l), $locales)),
            'kinds' => $kinds,
            'placeholders' => EmailTexts::PLACEHOLDERS,
            'token_id' => self::CSRF_ID,
        ]);
    }
}
