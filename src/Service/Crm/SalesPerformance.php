<?php

declare(strict_types=1);

namespace App\Service\Crm;

use App\Entity\Deal;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;

/**
 * How well the pipeline works (SalesPerformanceController). Deals closed in a period: win rate, time to win, why the
 * others were lost, results per owner and per source of the client. Open deals: what should close each month, weighted
 * by probability. Amounts per currency, never converted.
 *
 * @phpstan-type Group array{name: string, won: int, lost: int, rate: float, amounts: array<string, float>}
 * @phpstan-type Month array{month: string, deals: int, amounts: array<string, array{amount: float, weighted: float}>}
 */
final readonly class SalesPerformance
{
    /** Months of the forecast; what closes later is counted together. */
    public const int MONTHS = 6;

    public function __construct(private EntityManagerInterface $em)
    {
    }

    /**
     * @return array{
     *     won: int, lost: int, rate: float, days: float|null, amounts: array<string, float>,
     *     reasons: array<string, int>, owners: list<Group>, sources: list<Group>
     * } rate in percent; days = average from the deal's creation to the win; reasons by frequency, '' = not given
     */
    public function closed(DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        /** @var list<Deal> $deals */
        $deals = $this->em->createQuery('SELECT d, p, o FROM ' . Deal::class . ' d LEFT JOIN d.prospect p LEFT JOIN d.owner o WHERE d.closedAt >= :from AND d.closedAt < :to')
            ->setParameters(['from' => $from, 'to' => $to])->getResult();
        $won = 0;
        $days = [];
        $reasons = $amounts = $owners = $sources = [];
        foreach ($deals as $deal) {
            $isWon = $deal->getStage() === 'won';
            if ($isWon) {
                ++$won;
                $amounts[$deal->getCurrency()] = ($amounts[$deal->getCurrency()] ?? 0.0) + ($deal->getAmount() ?? 0.0);
                if ($deal->getCreatedAt() !== null && $deal->getClosedAt() !== null) {
                    $days[] = max(0, (int) $deal->getCreatedAt()->diff($deal->getClosedAt())->format('%r%a'));
                }
            } else {
                $reason = $deal->getLostReason() ?? '';
                $reasons[$reason] = ($reasons[$reason] ?? 0) + 1;
            }
            $owners[$deal->getOwner()?->getUserIdentifier() ?? ''][] = $deal;
            $sources[mb_strtolower($deal->getProspect()?->getSource() ?? '')][] = $deal;
        }
        arsort($reasons);
        ksort($amounts);

        return [
            'won' => $won, 'lost' => \count($deals) - $won, 'rate' => self::rate($won, \count($deals)),
            'days' => $days !== [] ? round(array_sum($days) / \count($days), 1) : null,
            'amounts' => $amounts, 'reasons' => $reasons, 'owners' => self::groups($owners), 'sources' => self::groups($sources),
        ];
    }

    /**
     * Open deals by expected closing month: '' = no date, 'late' = date passed, 'later' = after the months shown.
     *
     * @return list<Month>
     */
    public function forecast(DateTimeImmutable $today = new DateTimeImmutable('today')): array
    {
        $first = $today->modify('first day of this month');
        $end = $first->modify('+' . self::MONTHS . ' months');
        /** @var array<string, list<Deal>> $months */
        $months = ['late' => []];
        for ($month = $first; $month < $end; $month = $month->modify('+1 month')) {
            $months[$month->format('Y-m')] = [];
        }
        $months += ['later' => [], '' => []];
        /** @var list<Deal> $deals */
        $deals = $this->em->createQuery('SELECT d FROM ' . Deal::class . " d WHERE d.stage NOT IN ('won', 'lost')")->getResult();
        foreach ($deals as $deal) {
            $close = $deal->getExpectedClose();
            $key = match (true) {
                $close === null => '',
                $deal->isLate($today) => 'late',
                $close >= $end => 'later',
                default => $close->format('Y-m'),
            };
            $months[$key] = [...$months[$key] ?? [], $deal];
        }
        $forecast = [];
        foreach ($months as $month => $list) {
            if ($list === [] && \in_array($month, ['late', 'later', ''], true)) {
                continue;
            }
            $amounts = [];
            foreach ($list as $deal) {
                $sum = $amounts[$deal->getCurrency()] ?? ['amount' => 0.0, 'weighted' => 0.0];
                $amounts[$deal->getCurrency()] = ['amount' => $sum['amount'] + ($deal->getAmount() ?? 0.0), 'weighted' => $sum['weighted'] + $deal->getWeightedAmount()];
            }
            ksort($amounts);
            $forecast[] = ['month' => (string) $month, 'deals' => \count($list), 'amounts' => $amounts];
        }

        return $forecast;
    }

    /**
     * @param array<array-key, non-empty-list<Deal>> $groups
     *
     * @return list<Group> most deals won first
     */
    private static function groups(array $groups): array
    {
        $result = [];
        foreach ($groups as $name => $deals) {
            $won = array_filter($deals, static fn (Deal $deal): bool => $deal->getStage() === 'won');
            $amounts = [];
            foreach ($won as $deal) {
                $amounts[$deal->getCurrency()] = ($amounts[$deal->getCurrency()] ?? 0.0) + ($deal->getAmount() ?? 0.0);
            }
            $result[] = ['name' => (string) $name, 'won' => \count($won), 'lost' => \count($deals) - \count($won), 'rate' => self::rate(\count($won), \count($deals)), 'amounts' => $amounts];
        }
        usort($result, static fn (array $a, array $b): int => [$b['won'], $b['rate']] <=> [$a['won'], $a['rate']]);

        return $result;
    }

    private static function rate(int $won, int $total): float
    {
        return $total > 0 ? round(100 * $won / $total, 1) : 0.0;
    }
}
