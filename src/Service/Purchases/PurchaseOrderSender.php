<?php

declare(strict_types=1);

namespace App\Service\Purchases;

use App\Entity\PurchaseOrder;
use App\Service\Billing\DocumentSender;
use App\Service\Billing\EmailTexts;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\UriSigner;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Extra\Intl\IntlExtension;

/**
 * Emails a purchase order to its supplier as a signed link (SharedPurchaseOrderController), like DocumentSender does
 * for quotes and invoices: no account needed, valid 60 days. A draft becomes "ordered".
 */
final readonly class PurchaseOrderSender
{
    public function __construct(
        private UriSigner $signer,
        private UrlGeneratorInterface $urls,
        private MailerInterface $mailer,
        private TranslatorInterface $translator,
        private EntityManagerInterface $em,
        private LoggerInterface $logger,
        private ClockInterface $clock,
        private EmailTexts $texts,
    ) {
    }

    public function url(PurchaseOrder $order, string $locale): string
    {
        return $this->signer->sign(
            $this->urls->generate('shared_purchase_order', ['_locale' => $locale, 'id' => $order->getId()], UrlGeneratorInterface::ABSOLUTE_URL),
            new \DateInterval(DocumentSender::VALIDITY),
        );
    }

    /** @return bool false when the supplier has no address or the email could not be handed over */
    public function send(PurchaseOrder $order, string $locale): bool
    {
        $email = (string) $order->getSupplier()?->getEmail();
        if ($email === '') {
            return false;
        }
        $params = [
            '%ref%' => $order->getReference(),
            '%total%' => (new IntlExtension())->formatCurrency($order->getTotal(), $order->getCurrency(), [], $locale),
            '%due%' => '-',
            '%client%' => (string) $order->getSupplier()?->getName(),
        ];
        $subject = $this->texts->subject('purchase_order', $params, $locale);
        try {
            $this->mailer->send((new TemplatedEmail())
                ->to($email)
                ->subject($subject)
                ->locale($locale)
                ->htmlTemplate('main/email/email.html.twig')
                ->context([
                    'subject' => $subject,
                    'body' => $this->texts->body('purchase_order', $params, $locale),
                    'username' => $order->getSupplier()?->getName(),
                    'verifLink' => $this->url($order, $locale),
                    'linkLabel' => $this->translator->trans('document.mail.button_purchase_order', [], 'messages', $locale),
                ]));
        } catch (\Throwable $e) {
            $this->logger->error('Purchase order email not sent', ['order' => $order->getReference(), 'exception' => $e]);

            return false;
        }
        $order->setSentAt($this->clock->now());
        if ($order->getStatus() === 'draft') {
            $order->setStatus('ordered');
        }
        $this->em->flush();

        return true;
    }
}
