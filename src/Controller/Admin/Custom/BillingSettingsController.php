<?php

declare(strict_types=1);

namespace App\Controller\Admin\Custom;

use App\Accounting\MainCurrency;
use App\Entity\BillingSettings;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Intl\Currencies;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** Paramètres → Billing: the main currency, what every new invoice gets and how long new quotes stand (BillingSettings). */
#[IsGranted('ROLE_ADMIN')]
final class BillingSettingsController extends AbstractController
{
    private const string CSRF_ID = 'billing_settings';

    #[Route(path: '/admin/settings/billing', name: 'admin_billing_settings', methods: ['GET', 'POST'])]
    public function __invoke(Request $request, EntityManagerInterface $em, MainCurrency $main): Response
    {
        $settings = $em->getRepository(BillingSettings::class)->findOneBy([]) ?? (new BillingSettings())->setCurrency($main->get());
        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid(self::CSRF_ID, $request->request->getString('_token'))) {
                throw $this->createAccessDeniedException('Invalid CSRF token.');
            }
            $duty = str_replace(',', '.', trim($request->request->getString('stamp_duty'))) ?: '0';
            $currency = strtoupper(trim($request->request->getString('currency')));
            $stampCurrency = strtoupper(trim($request->request->getString('stamp_currency')));
            $validity = trim($request->request->getString('quote_validity')) ?: '0';
            if (is_numeric($duty) && (float) $duty >= 0 && ctype_digit($validity) && Currencies::exists($currency) && Currencies::exists($stampCurrency)) {
                $em->persist($settings->setCurrency($currency)->setStamp((float) $duty, $stampCurrency)->setQuoteValidityDays((int) $validity));
                $em->flush();
                $this->addFlash('success', 'admin.billing.saved');
            } else {
                $this->addFlash('danger', 'admin.billing.invalid');
            }

            return $this->redirectToRoute('admin_billing_settings');
        }

        return $this->render('admin/billing/settings.html.twig', ['billing_settings' => $settings, 'currencies' => $main->choices(), 'token_id' => self::CSRF_ID]);
    }
}
