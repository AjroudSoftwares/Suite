<?php

declare(strict_types=1);

namespace App\Service\Crm;

use App\Entity\Contact;
use App\Entity\Invoice;
use App\Entity\Meeting;
use App\Entity\Prospect;
use App\Entity\Quote;
use DateTimeImmutable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;

final readonly class SalesFigures
{
    public function __construct(private EntityManagerInterface $entityManager)
    {
    }

    public function newRequests(DateTimeImmutable $since): int
    {
        return $this->count(Contact::class, 'e.createdAt >= :date', $since);
    }

    public function upcomingMeetings(DateTimeImmutable $now): int
    {
        return $this->count(Meeting::class, 'e.confirmDate >= :date', $now);
    }

    public function meetingsToConfirm(): int
    {
        return $this->count(Meeting::class, 'e.confirmDate IS NULL');
    }

    public function prospects(): int
    {
        return $this->count(Prospect::class);
    }

    public function quotes(DateTimeImmutable $since): int
    {
        return $this->count(Quote::class, 'e.createdAt >= :date', $since);
    }

    /**
     * Unpaid invoices by currency.
     *
     * @return array<string, array{count: int, total: float, overdue: int}>
     */
    public function unpaid(DateTimeImmutable $today): array
    {
        $result = [];
        foreach ($this->entityManager->getRepository(Invoice::class)->findBy(['Paid' => false]) as $invoice) {
            $currency = $invoice->getDevise() ?: 'EUR';
            $result[$currency] ??= ['count' => 0, 'total' => 0.0, 'overdue' => 0];
            ++$result[$currency]['count'];
            $result[$currency]['total'] += $invoice->getTotal();
            $result[$currency]['overdue'] += (int) ($invoice->getDueDate() !== null && $invoice->getDueDate() < $today);
        }
        ksort($result);

        return $result;
    }

    /** @param class-string $entity */
    private function count(string $entity, ?string $condition = null, ?DateTimeImmutable $date = null): int
    {
        $query = $this->entityManager->createQueryBuilder()->select('COUNT(e.id)')->from($entity, 'e');
        if ($condition !== null) {
            $query->andWhere($condition);
        }
        if ($date !== null) {
            $query->setParameter('date', $date, Types::DATETIME_IMMUTABLE);
        }

        return (int) $query->getQuery()->getSingleScalarResult();
    }
}
