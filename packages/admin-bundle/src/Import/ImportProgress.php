<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Import;

/**
 * Where a background import stands, as BackgroundImports::progress() lists it on the import page: lines done out of
 * the total, the counts so far, the first rejected lines, and the reason when it failed.
 */
final readonly class ImportProgress
{
    public const string RUNNING = 'running';
    public const string DONE = 'done';
    public const string FAILED = 'failed';

    /**
     * @param self::RUNNING|self::DONE|self::FAILED                          $status
     * @param array{created: int, updated: int, skipped: int, rejected: int} $counts
     * @param array<int, list<string>>                                       $errors problems by line number
     */
    public function __construct(
        public string $id,
        public string $file,
        public ?string $user,
        public \DateTimeImmutable $at,
        public string $status,
        public int $total,
        public int $done,
        public array $counts,
        public array $errors = [],
        public ?string $error = null,
    ) {
    }

    public function percent(): int
    {
        return $this->total > 0 ? (int) floor(100 * $this->done / $this->total) : 100;
    }

    public function isRunning(): bool
    {
        return $this->status === self::RUNNING;
    }
}
