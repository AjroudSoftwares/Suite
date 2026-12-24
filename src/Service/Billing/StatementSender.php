<?php

declare(strict_types=1);

namespace App\Service\Billing;

use App\Entity\AbstractProspect;
use DateInterval;
use DateTimeImmutable;
use Psr\Log\LoggerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\HttpFoundation\UriSigner;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Throwable;
use Twig\Extra\Intl\IntlExtension;

/**
 * Emails a client's statement of account (ClientStatement) for a period as a signed link (SharedStatementController),
 * like DocumentSender does for a document: no account needed, the link expires after DocumentSender::VALIDITY.
 * %ref% is the period, %total% the closing balance (one per currency), %due% is not used.
 */
final readonly class StatementSender
{
    public function __construct(
        private UriSigner $signer,
        private UrlGeneratorInterface $urlGenerator,
        private MailerInterface $mailer,
        private TranslatorInterface $translator,
        private LoggerInterface $logger,
        private ClientStatement $statement,
        private EmailTexts $texts,
    ) {
    }

    /** $to is the last day shown, included. */
    public function url(AbstractProspect $client, DateTimeImmutable $from, DateTimeImmutable $to, string $locale): string
    {
        return $this->signer->sign(
            $this->urlGenerator->generate('shared_statement', [
                '_locale' => $locale,
                'id' => $client->getId(),
                'from' => $from->format('Y-m-d'),
                'to' => $to->format('Y-m-d'),
            ], UrlGeneratorInterface::ABSOLUTE_URL),
            new DateInterval(DocumentSender::VALIDITY),
        );
    }

    /** The address the statement goes to, or null when the client has none (nor a main contact person). */
    public function recipient(AbstractProspect $client): ?string
    {
        $email = $client->getRecipient();

        return $email === null || $email === '' ? null : $email;
    }

    public function send(AbstractProspect $client, DateTimeImmutable $from, DateTimeImmutable $to, string $locale): bool
    {
        $email = $this->recipient($client);
        if ($email === null) {
            return false;
        }
        $intl = new IntlExtension();
        $balances = [];
        foreach ($this->statement->of($client, $from, $to->modify('+1 day')) as $currency => $statement) {
            $balances[] = $intl->formatCurrency($statement['closing'], $currency, [], $locale);
        }
        $params = [
            '%ref%' => $from->format('d/m/Y') . ' – ' . $to->format('d/m/Y'),
            '%total%' => $balances === [] ? '0' : implode(', ', $balances),
            '%due%' => '-',
            '%client%' => (string) $client->getUsername(),
        ];
        $subject = $this->texts->subject('statement', $params, $locale);

        try {
            $this->mailer->send((new TemplatedEmail())
                ->to($email)
                ->subject($subject)
                ->locale($locale)
                ->htmlTemplate('main/email/email.html.twig')
                ->context([
                    'subject' => $subject,
                    'body' => $this->texts->body('statement', $params, $locale),
                    'username' => $client->getUsername(),
                    'verifLink' => $this->url($client, $from, $to, $locale),
                    'linkLabel' => $this->translator->trans('document.mail.button_statement', [], 'messages', $locale),
                ]));
        } catch (Throwable $e) {
            $this->logger->error('Statement email not sent', ['client' => $client->getId(), 'exception' => $e]);

            return false;
        }

        return true;
    }
}
