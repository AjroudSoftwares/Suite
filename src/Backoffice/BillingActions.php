<?php

declare(strict_types=1);

namespace App\Backoffice;

use AjroudSoftwares\AdminBundle\Action\ActionResult;
use App\Entity\AbstractQuote;
use App\Service\Billing\DocumentSender;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/** Shared by the quote and invoice admins: print (the existing printable page) and send by email. */
final readonly class BillingActions
{
    /** Status values computed by the entities, with their labels (messages: status.*). */
    public const array STATUSES = [
        'draft' => 'status.draft',
        'sent' => 'status.sent',
        'accepted' => 'status.accepted',
        'expired' => 'status.expired',
        'paid' => 'status.paid',
        'overdue' => 'status.overdue',
    ];

    public function __construct(
        private DocumentSender $sender,
        private UrlGeneratorInterface $urls,
        private EmailLocale $locale,
    ) {
    }

    public function print(AbstractQuote $document): ActionResult
    {
        return ActionResult::redirect($this->urls->generate('admin_document', ['id' => $document->idBase32()]));
    }

    public function send(AbstractQuote $document): ActionResult
    {
        if ((string) $document->getProspect()?->getRecipient() === '') {
            return ActionResult::error('admin.action.no_email');
        }
        $refusal = $this->sender->refusal($document);
        if ($refusal !== null) {
            return ActionResult::error($refusal[0], $refusal[1]);
        }

        return $this->sender->send($document, $this->locale->chosen())
            ? ActionResult::success('admin.action.sent', ['%reference%' => $document->getReference(), '%email%' => (string) $document->getProspect()?->getRecipient()])
            : ActionResult::error('admin.action.not_sent');
    }
}
