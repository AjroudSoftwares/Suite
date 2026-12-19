<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Import;

/**
 * One import into an admin, as an ImportHistory keeps it: who ran it, when, from which file and profile, the counts,
 * and what changed (each record created, each record updated with its form values before and after), so that it can
 * be undone. toArray()/fromArray() give plain arrays for storage (JSON).
 */
final readonly class ImportRun
{
    /**
     * @param array{created: int, updated: int, skipped: int, rejected: int}                                     $counts
     * @param list<array{admin: string, id: string, before: array<string, mixed>|null, after: array<string, mixed>}> $changes in import order; `before` is null for a created record
     */
    public function __construct(
        public string $id,
        public string $admin,
        public string $file,
        public ?string $profile,
        public ?string $user,
        public \DateTimeImmutable $at,
        public array $counts,
        public array $changes,
        public ?\DateTimeImmutable $undoneAt = null,
    ) {
    }

    /** The same run, marked as undone. */
    public function undone(\DateTimeImmutable $at = new \DateTimeImmutable()): self
    {
        return new self($this->id, $this->admin, $this->file, $this->profile, $this->user, $this->at, $this->counts, $this->changes, $at);
    }

    /** Whether there is anything left to undo. */
    public function canUndo(): bool
    {
        return $this->undoneAt === null && $this->changes !== [];
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'id' => $this->id, 'admin' => $this->admin, 'file' => $this->file, 'profile' => $this->profile, 'user' => $this->user,
            'at' => $this->at->format(\DATE_ATOM), 'counts' => $this->counts, 'changes' => $this->changes,
            'undoneAt' => $this->undoneAt?->format(\DATE_ATOM),
        ];
    }

    /** @param array<mixed> $data as from toArray() */
    public static function fromArray(array $data): self
    {
        $text = static fn (string $key): ?string => \is_scalar($data[$key] ?? null) ? (string) $data[$key] : null;
        $counts = \is_array($data['counts'] ?? null) ? $data['counts'] : [];
        $count = static fn (string $key): int => is_numeric($counts[$key] ?? null) ? (int) $counts[$key] : 0;
        $changes = [];
        foreach (\is_array($data['changes'] ?? null) ? $data['changes'] : [] as $change) {
            if (\is_array($change) && \is_string($change['admin'] ?? null) && \is_scalar($change['id'] ?? null)) {
                $changes[] = [
                    'admin' => $change['admin'],
                    'id' => (string) $change['id'],
                    'before' => \is_array($change['before'] ?? null) ? self::values($change['before']) : null,
                    'after' => \is_array($change['after'] ?? null) ? self::values($change['after']) : [],
                ];
            }
        }
        $undone = $text('undoneAt');

        return new self(
            $text('id') ?? '',
            $text('admin') ?? '',
            $text('file') ?? '',
            $text('profile'),
            $text('user'),
            new \DateTimeImmutable($text('at') ?? 'now'),
            ['created' => $count('created'), 'updated' => $count('updated'), 'skipped' => $count('skipped'), 'rejected' => $count('rejected')],
            $changes,
            $undone !== null ? new \DateTimeImmutable($undone) : null,
        );
    }

    /**
     * @param array<mixed> $values
     *
     * @return array<string, mixed>
     */
    private static function values(array $values): array
    {
        $named = [];
        foreach ($values as $name => $value) {
            $named[(string) $name] = $value;
        }

        return $named;
    }
}
