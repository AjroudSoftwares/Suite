<?php

declare(strict_types=1);

namespace App\Service\Log;

use DateTimeImmutable;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Reads Monolog's daily rotating files ({env}-YYYY-MM-DD.log) for the admin log viewer.
 *
 * Files are read backwards (newest entry first) and reading stops as soon as the requested page is
 * full, so the cost depends on the page size, not on the size of the log file.
 */
final readonly class LogReader
{
    /** Monolog level names, lowest to highest severity. */
    public const LEVELS = ['DEBUG', 'INFO', 'NOTICE', 'WARNING', 'ERROR', 'CRITICAL', 'ALERT', 'EMERGENCY'];

    private const LINE_PATTERN = '/^\[(?<datetime>[^\]]+)\] (?<channel>[\w-]+)\.(?<level>[A-Z]+): (?<content>.*)$/';
    private const CHUNK_SIZE = 65536;

    public function __construct(
        #[Autowire('%kernel.logs_dir%')]
        private string $logDir,
        #[Autowire('%kernel.environment%')]
        private string $environment,
    ) {
    }

    /**
     * Days that have a log file, newest first.
     *
     * @return list<string> dates as Y-m-d
     */
    public function availableDates(): array
    {
        $dates = [];
        foreach (glob($this->logDir . '/' . $this->environment . '-*.log') ?: [] as $file) {
            if (preg_match('/-(\d{4}-\d{2}-\d{2})\.log$/', $file, $m)) {
                $dates[] = $m[1];
            }
        }
        rsort($dates);

        return $dates;
    }

    /**
     * One page of entries for a day, newest first.
     *
     * @param string|null $level exact level to show (e.g. "ERROR"), or null for all levels
     *
     * @return array{entries: list<LogEntry>, page: int, hasNext: bool}
     */
    public function read(string $date, ?string $level = null, ?string $search = null, int $page = 1, int $perPage = 20): array
    {
        $page = max(1, $page);
        $perPage = max(1, $perPage);
        $skip = ($page - 1) * $perPage;
        $entries = [];
        $hasNext = false;
        $level = $level !== null && $level !== '' ? strtoupper($level) : null;

        foreach ($this->entriesBackwards($date) as $entry) {
            if (($level !== null && $entry->level !== $level) || ($search !== null && $search !== '' && !$entry->contains($search))) {
                continue;
            }
            if ($skip > 0) {
                --$skip;
                continue;
            }
            if (count($entries) === $perPage) {
                $hasNext = true;
                break;
            }
            $entries[] = $entry;
        }

        return ['entries' => $entries, 'page' => $page, 'hasNext' => $hasNext];
    }

    /**
     * Counts per level (WARNING and above) and the latest errors since a given time, for the dashboard block.
     *
     * @return array{counts: array<string, int>, errors: int, warnings: int, latest: list<LogEntry>}
     */
    public function summary(DateTimeImmutable $since, int $latest = 5): array
    {
        $counts = array_fill_keys(array_slice(self::LEVELS, array_search('WARNING', self::LEVELS, true)), 0);
        $errors = 0;
        $warnings = 0;
        $latestEntries = [];

        $sinceDay = $since->format('Y-m-d');
        foreach ($this->availableDates() as $date) {
            if ($date < $sinceDay) {
                break;
            }
            foreach ($this->entriesBackwards($date) as $entry) {
                if ($entry->datetime < $since) {
                    break 2;
                }
                if (isset($counts[$entry->level])) {
                    ++$counts[$entry->level];
                }
                if ($entry->isAtLeast('ERROR')) {
                    ++$errors;
                    if (count($latestEntries) < $latest) {
                        $latestEntries[] = $entry;
                    }
                } elseif ($entry->level === 'WARNING') {
                    ++$warnings;
                }
            }
        }

        return ['counts' => $counts, 'errors' => $errors, 'warnings' => $warnings, 'latest' => $latestEntries];
    }

    public static function isValidDate(string $date): bool
    {
        return (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', $date);
    }

    /**
     * @return \Generator<LogEntry>
     */
    private function entriesBackwards(string $date): \Generator
    {
        if (!self::isValidDate($date)) {
            throw new \InvalidArgumentException('Invalid log date.');
        }
        $file = $this->logDir . '/' . $this->environment . '-' . $date . '.log';
        if (!is_file($file) || !($handle = fopen($file, 'rb'))) {
            return;
        }

        try {
            foreach ($this->linesBackwards($handle) as $line) {
                if (preg_match(self::LINE_PATTERN, $line, $m)) {
                    try {
                        $datetime = new DateTimeImmutable($m['datetime']);
                    } catch (\Exception) {
                        continue;
                    }
                    yield new LogEntry($datetime, $m['channel'], $m['level'], $m['content']);
                }
            }
        } finally {
            fclose($handle);
        }
    }

    /**
     * Yields the lines of a file from the last one to the first, reading fixed-size chunks from the end.
     *
     * @param resource $handle
     *
     * @return \Generator<string>
     */
    private function linesBackwards($handle): \Generator
    {
        fseek($handle, 0, SEEK_END);
        $position = ftell($handle);
        $buffer = '';

        while ($position > 0) {
            $read = min(self::CHUNK_SIZE, $position);
            $position -= $read;
            fseek($handle, $position);
            $buffer = fread($handle, $read) . $buffer;

            $lines = explode("\n", $buffer);
            // The first piece may be the tail of a line that starts in the previous chunk.
            $buffer = array_shift($lines);
            for ($i = count($lines) - 1; $i >= 0; --$i) {
                if ($lines[$i] !== '') {
                    yield rtrim($lines[$i], "\r");
                }
            }
        }

        if ($buffer !== '') {
            yield rtrim($buffer, "\r");
        }
    }
}
