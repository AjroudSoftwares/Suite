<?php

declare(strict_types=1);

namespace App\Service\Crm;

use App\Twig\PlainText;
use App\Entity\AbstractProspect;
use App\Entity\Client;
use App\Entity\Contact;
use App\Entity\DocumentLine;
use App\Entity\Invoice;
use App\Entity\Meeting;
use App\Entity\Prospect;
use App\Entity\Quote;
use DateTime;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Uid\Ulid;

/** The next step of a lead: request → prospect → client, and quote → invoice. */
final readonly class LeadConverter
{
    public const PAYMENT_DAYS = 30;

    public function __construct(private EntityManagerInterface $entityManager)
    {
    }

    /** Someone who wrote before keeps one record: matched by email. */
    public function toProspect(Contact $contact): AbstractProspect
    {
        $email = strtolower(trim((string) $contact->getEmail()));
        $prospect = $email === '' ? null : $this->entityManager
            ->createQuery('SELECT p FROM ' . AbstractProspect::class . ' p WHERE LOWER(p.email) = :email ORDER BY p.id')
            ->setParameter('email', $email)
            ->setMaxResults(1)
            ->getOneOrNullResult();
        if ($prospect === null) {
            $prospect = (new Prospect())
                ->setUsername($contact->getName())
                ->setEmail($email ?: null)
                ->setSource(mb_substr($contact->getAttribution()['source'] ?? 'website', 0, 60))
                ->setDescription(trim($contact->getSubject() . "\n" . PlainText::of($contact->getMessage())));
            $this->entityManager->persist($prospect);
        }
        if ($contact instanceof Meeting) {
            $contact->setProspect($prospect);
            if ($contact->getService()) {
                $prospect->addService($contact->getService());
            }
        }
        $this->entityManager->flush();

        return $prospect;
    }

    /** Same record (quotes, meetings and services stay attached): only its type changes. */
    public function toClient(Prospect $prospect): Client
    {
        $id = $prospect->getId();
        $this->entityManager->getConnection()->update(
            'prospect',
            ['discr' => 'client', 'code' => new Ulid()],
            ['id' => $id, 'discr' => 'prospect'],
            ['code' => 'ulid'],
        );
        $this->entityManager->clear();

        return $this->entityManager->find(Client::class, $id) ?? throw new \LogicException(\sprintf('Prospect %s was not converted.', $id));
    }

    public function toInvoice(Quote $quote): Invoice
    {
        $invoice = (new Invoice())
            ->setAmount($quote->getAmount())
            ->setTva($quote->getTva())
            ->setDevise($quote->getDevise())
            ->setProspect($quote->getProspect())
            ->setDueDate(new DateTime('today +' . self::PAYMENT_DAYS . ' days'));
        foreach ($quote->getServices() as $service) {
            $invoice->addService($service);
        }
        foreach ($quote->getLines() as $line) {
            $invoice->addLine((new DocumentLine())
                ->setProduct($line->getProduct())
                ->setPosition($line->getPosition())
                ->setDescription($line->getDescription())
                ->setQuantity($line->getQuantity())
                ->setUnit($line->getUnit())
                ->setUnitPrice($line->getUnitPrice()));
        }
        $invoice->setStartDate(new DateTime('today'));
        $invoice->setEndDate(new DateTime('today'));
        $this->entityManager->persist($invoice);
        $this->entityManager->flush();

        return $invoice;
    }
}
