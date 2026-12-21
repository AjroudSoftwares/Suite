<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Deal;
use App\Entity\Invoice;
use App\Entity\Meeting;
use App\Entity\Task;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;

/**
 * One month of dates from the records: meetings (confirmed, or the dates proposed), tasks due, unpaid invoices due
 * and expected deal closes. Each kind only for a user who may open its admin.
 */
final readonly class Calendar
{
    /** Admin names, in the order a day lists them. */
    public const array RESOURCES = ['meeting', 'task', 'invoice', 'deal'];

    public function __construct(private EntityManagerInterface $em, private Security $security)
    {
    }

    /**
     * @param bool $mine only the tasks assigned to the user and the deals they own
     *
     * @return array<string, list<array{date: \DateTimeInterface, kind: string, resource: string, record: object, late: bool}>> by day (Y-m-d)
     */
    public function month(\DateTimeImmutable $month, bool $mine = false): array
    {
        $from = $month->modify('first day of this month midnight');
        $to = $from->modify('+1 month');
        $today = new \DateTimeImmutable('today');
        $user = $this->security->getUser();
        $me = $mine && $user instanceof User ? $user : null;
        $days = [];
        $add = static function (?\DateTimeInterface $date, string $kind, string $resource, object $record, bool $late = false) use (&$days, $from, $to): void {
            if ($date !== null && $date >= $from && $date < $to) {
                $days[$date->format('Y-m-d')][] = ['date' => $date, 'kind' => $kind, 'resource' => $resource, 'record' => $record, 'late' => $late];
            }
        };

        if ($this->can('meeting')) {
            $confirmed = $this->em->createQuery('SELECT m FROM ' . Meeting::class . ' m WHERE m.confirmDate >= :from AND m.confirmDate < :to')
                ->setParameters(['from' => \DateTime::createFromImmutable($from), 'to' => \DateTime::createFromImmutable($to)])->getResult();
            foreach ($confirmed as $meeting) {
                $add($meeting->getConfirmDate(), 'meeting', 'meeting', $meeting);
            }
            // Not confirmed yet: the dates the visitor proposed (asked within the last three months).
            $pending = $this->em->createQuery('SELECT m FROM ' . Meeting::class . ' m WHERE m.confirmDate IS NULL AND m.createdAt >= :since')
                ->setParameter('since', \DateTime::createFromImmutable($from->modify('-3 months')))->getResult();
            foreach ($pending as $meeting) {
                foreach ($meeting->getDates() as $date) {
                    $add($date, 'meeting_proposed', 'meeting', $meeting);
                }
            }
        }
        if ($this->can('task')) {
            $query = $this->em->createQueryBuilder()->select('t')->from(Task::class, 't')
                ->where('t.dueAt >= :from AND t.dueAt < :to')->setParameter('from', $from)->setParameter('to', $to);
            if ($me !== null) {
                $query->andWhere('t.assignee = :me')->setParameter('me', $me);
            }
            foreach ($query->getQuery()->getResult() as $task) {
                $add($task->getDueAt(), $task->isDone() ? 'task_done' : 'task', 'task', $task, $task->isOverdue());
            }
        }
        if ($this->can('invoice')) {
            $invoices = $this->em->createQuery('SELECT i FROM ' . Invoice::class . ' i WHERE i.dueDate >= :from AND i.dueDate < :to AND i.sentAt IS NOT NULL AND (i.Paid = false OR i.Paid IS NULL)')
                ->setParameters(['from' => \DateTime::createFromImmutable($from), 'to' => \DateTime::createFromImmutable($to)])->getResult();
            foreach ($invoices as $invoice) {
                $add($invoice->getDueDate(), 'invoice_due', 'invoice', $invoice, $invoice->getDueDate() !== null && $invoice->getDueDate() < $today);
            }
        }
        if ($this->can('deal')) {
            $query = $this->em->createQueryBuilder()->select('d')->from(Deal::class, 'd')
                ->where('d.expectedClose >= :from AND d.expectedClose < :to AND d.stage NOT IN (:closed)')
                ->setParameter('from', $from)->setParameter('to', $to)->setParameter('closed', ['won', 'lost']);
            if ($me !== null) {
                $query->andWhere('d.owner = :me')->setParameter('me', $me);
            }
            foreach ($query->getQuery()->getResult() as $deal) {
                $add($deal->getExpectedClose(), 'deal_close', 'deal', $deal, $deal->getExpectedClose() !== null && $deal->getExpectedClose() < $today);
            }
        }

        foreach ($days as &$events) {
            usort($events, static fn (array $a, array $b): int => [$a['date']->format('H:i') === '00:00', $a['date']->format('H:i'), array_search($a['resource'], self::RESOURCES, true)]
                <=> [$b['date']->format('H:i') === '00:00', $b['date']->format('H:i'), array_search($b['resource'], self::RESOURCES, true)]);
        }

        return $days;
    }

    private function can(string $resource): bool
    {
        return $this->security->isGranted('ADMIN_' . strtoupper($resource) . '_INDEX');
    }
}
