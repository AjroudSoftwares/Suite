<?php

declare(strict_types=1);

namespace App\Service\Crm;

use App\Entity\Deal;
use App\Entity\DealStage;
use Doctrine\DBAL\Exception as DbalException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\String\Slugger\AsciiSlugger;
use Symfony\Contracts\Service\ResetInterface;

/**
 * The stages a deal goes through: the ones of Paramètres → Deal stages, or the usual ones (Deal::STAGES), then won and
 * lost. Read once per request.
 */
final class DealStages implements ResetInterface
{
    public const array CLOSED = ['won', 'lost'];
    public const int MAX = 12;

    /** @var array<string, array{label: string, probability: int}>|null */
    private ?array $all = null;

    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    /** @return array<string, array{label: string, probability: int}> by code, in order; label: a text or a translation key */
    public function all(): array
    {
        if ($this->all !== null) {
            return $this->all;
        }
        $stages = [];
        try {
            // Plain SQL: also asked while deals are being loaded (DealStageListener).
            foreach ($this->em->getConnection()->fetchAllAssociative('SELECT code, label, probability FROM deal_stage ORDER BY position, id') as $row) {
                $code = (string) $row['code'];
                $stages[$code] = ['label' => $row['label'] !== null ? (string) $row['label'] : self::defaultLabel($code), 'probability' => (int) $row['probability']];
            }
        } catch (DbalException) { // the migration has not run
        }
        foreach ($stages === [] ? Deal::STAGES : self::CLOSED as $code) {
            $stages[$code] = ['label' => self::defaultLabel($code), 'probability' => Deal::STAGE_PROBABILITY[$code]];
        }

        return $this->all = $stages;
    }

    /** @return list<string> */
    public function codes(): array
    {
        return array_map(strval(...), array_keys($this->all()));
    }

    /** @return array<string, string> code => label (a text or a translation key) */
    public function labels(): array
    {
        return array_column(array_map(static fn (string $code, array $stage): array => [$code, $stage['label']], $this->codes(), $this->all()), 1, 0);
    }

    /** @return array<string, int> */
    public function probabilities(): array
    {
        return array_map(static fn (array $stage): int => $stage['probability'], $this->all());
    }

    /** A usual stage as this install names it: itself, or the open stage whose chance of winning is the closest. */
    public function closest(string $stage): string
    {
        $all = $this->probabilities();
        if (isset($all[$stage])) {
            return $stage;
        }
        $wanted = Deal::STAGE_PROBABILITY[$stage] ?? 0;
        unset($all['won'], $all['lost']);
        uasort($all, static fn (int $a, int $b): int => abs($a - $wanted) <=> abs($b - $wanted));

        return (string) (array_key_first($all) ?? 'lost');
    }

    /** @return array<string, int> deals per stage, for every stage in use */
    public function usage(): array
    {
        /** @var list<array{stage: string, deals: int|string}> $rows */
        $rows = $this->em->createQuery('SELECT d.stage AS stage, COUNT(d.id) AS deals FROM ' . Deal::class . ' d GROUP BY d.stage')->getArrayResult();

        return array_map(intval(...), array_column($rows, 'deals', 'stage'));
    }

    /**
     * Replaces the open stages with these, in this order. A stage left out is deleted, unless deals are at it.
     *
     * @param list<array{code: string, label: string, probability: int}> $stages code empty: a new one
     *
     * @return string|null what is wrong (translation key); nothing is saved then
     */
    public function save(array $stages): ?string
    {
        if ($stages === [] || \count($stages) > self::MAX) {
            return 'admin.deal_stage.error_count';
        }
        $kept = array_column($stages, 'code');
        $known = $this->all();
        foreach ($this->usage() as $code => $deals) {
            if (isset($known[$code]) && $deals > 0 && !\in_array($code, self::CLOSED, true) && !\in_array($code, $kept, true)) {
                return 'admin.deal_stage.error_used';
            }
        }
        $names = array_map(static fn (array $stage): string => mb_strtolower($stage['label']), $stages);
        if (\in_array('', $names, true) || \count(array_unique($names)) !== \count($names)) {
            return 'admin.deal_stage.error_names';
        }
        $saved = [];
        foreach ($this->em->getRepository(DealStage::class)->findAll() as $stage) {
            $saved[$stage->getCode()] = $stage;
        }
        $used = [];
        foreach ($stages as $position => $stage) {
            $code = isset($known[$stage['code']]) && !\in_array($stage['code'], self::CLOSED, true) ? $stage['code'] : $this->newCode($stage['label'], [...self::CLOSED, ...array_keys($known), ...$used]);
            $used[] = $code;
            $label = mb_substr($stage['label'], 0, 60);
            $probability = max(0, min(100, $stage['probability']));
            if (isset($saved[$code])) {
                $saved[$code]->update($label, $probability, $position);
            } else {
                $this->em->persist(new DealStage($code, $label, $probability, $position));
            }
        }
        foreach (array_diff_key($saved, array_flip($used)) as $stage) {
            $this->em->remove($stage);
        }
        $this->em->flush();
        $this->reset();

        return null;
    }

    public function reset(): void
    {
        $this->all = null;
    }

    private static function defaultLabel(string $code): string
    {
        return 'admin.deal.stage_' . $code;
    }

    /** @param list<string> $taken */
    private function newCode(string $label, array $taken): string
    {
        $base = substr((new AsciiSlugger())->slug($label, '_')->lower()->toString(), 0, 16) ?: 'stage';
        $code = $base;
        for ($number = 2; \in_array($code, $taken, true) || is_numeric($code); ++$number) {
            $code = $base . '_' . $number;
        }

        return $code;
    }
}
