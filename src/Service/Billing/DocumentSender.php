<?php

declare(strict_types=1);

namespace App\Service\Billing;

use App\Entity\AbstractQuote;
use App\Entity\Invoice;
use App\Event\DocumentSendingEvent;
use DateInterval;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\HttpFoundation\UriSigner;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Extra\Intl\IntlExtension;
use Throwable;

/**
 * Emails a quote or an invoice to its client as a signed link (SharedDocumentController): no account needed, the
 * client views and prints it ("Save as PDF"); with the billing-pro module, accepts a quote. The link expires after VALIDITY.
 */
final readonly class DocumentSender
{
    public const VALIDITY = 'P60D';

    public function __construct(
        private UriSigner $signer,
        private UrlGeneratorInterface $urlGenerator,
        private MailerInterface $mailer,
        private TranslatorInterface $translator,
        private EntityManagerInterface $entityManager,
        private LoggerInterface $logger,
        private EventDispatcherInterface $dispatcher,
        private EmailTexts $texts,
    ) {
    }

    public function url(AbstractQuote $document, string $locale): string
    {
        return $this->signer->sign(
            $this->urlGenerator->generate('shared_document', ['_locale' => $locale, 'id' => $document->idBase32()], UrlGeneratorInterface::ABSOLUTE_URL),
            new DateInterval(self::VALIDITY),
        );
    }

    /**
     * Why the document may not be sent now (a module refused it, e.g. an AI draft awaiting review), or null.
     *
     * @return array{string, array<string, string>}|null translation key and parameters
     */
    public function refusal(AbstractQuote $document): ?array
    {
        return $this->dispatcher->dispatch(new DocumentSendingEvent($document))->refusal();
    }

    /** $wording: an email text kind (EmailTexts::KINDS) in place of the document's own, e.g. a module's follow-up. */
    public function send(AbstractQuote $document, string $locale, ?string $wording = null): bool
    {
        if ($this->refusal($document) !== null) {
            return false;
        }
        $email = $document->getProspect()?->getRecipient();
        if ($email === null || $email === '') {
            return false;
        }
        $kind = $document instanceof Invoice ? 'invoice' : 'quote';
        // Sending an overdue invoice again is a payment reminder: same link, reminder wording.
        $wording ??= $document->getStatus() === 'overdue' ? 'reminder' : $kind;
        $params = [
            '%ref%' => $document->getReference(),
            '%total%' => (new IntlExtension())->formatCurrency($document->getTotal(), $document->getDevise() ?? 'EUR', [], $locale),
            '%due%' => $document instanceof Invoice && $document->getDueDate() !== null ? $document->getDueDate()->format('d/m/Y') : '-',
            '%client%' => (string) $document->getProspect()->getUsername(),
        ];
        $subject = $this->texts->subject($wording, $params, $locale);

        try {
            $this->mailer->send((new TemplatedEmail())
                ->to($email)
                ->subject($subject)
                ->locale($locale)
                ->htmlTemplate('main/email/email.html.twig')
                ->context([
                    'subject' => $subject,
                    'body' => $this->texts->body($wording, $params, $locale),
                    'username' => $document->getProspect()->getUsername(),
                    'verifLink' => $this->url($document, $locale),
                    'linkLabel' => $this->translator->trans('document.mail.button_' . $kind, [], 'messages', $locale),
                ]));
        } catch (Throwable $e) {
            $this->logger->error('Document email not sent', ['document' => $document->getReference(), 'exception' => $e]);

            return false;
        }
        // The first sending is the issue date (VAT summary, journals); a reminder must not move it to another period.
        $document->setSentAt($document->getSentAt() ?? new DateTimeImmutable());
        $this->entityManager->flush();

        return true;
    }
}
