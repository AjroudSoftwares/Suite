<?php

namespace App\Tests\Unit\Services;

use App\Service\Log\LogReader;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

class LogReaderTest extends TestCase
{
    private string $dir;
    private LogReader $reader;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/logreader_' . bin2hex(random_bytes(4));
        mkdir($this->dir);
        $this->reader = new LogReader($this->dir, 'prod');
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->dir . '/*') ?: []);
        rmdir($this->dir);
    }

    public function testAvailableDatesNewestFirstAndOnlyForTheEnvironment(): void
    {
        touch($this->dir . '/prod-2026-11-18.log');
        touch($this->dir . '/prod-2026-11-20.log');
        touch($this->dir . '/dev-2026-11-21.log');
        touch($this->dir . '/prod.log');

        $this->assertSame(['2026-11-20', '2026-11-18'], $this->reader->availableDates());
    }

    public function testReadsNewestFirstWithLevelFilter(): void
    {
        $this->writeLog('2026-11-20', [
            ['08:00:00', 'app', 'INFO', 'first info'],
            ['08:01:00', 'request', 'ERROR', 'boom'],
            ['08:02:00', 'app', 'WARNING', 'careful'],
            ['08:03:00', 'app', 'DEBUG', 'noise'],
        ]);

        // The level filter is exact: WARNING shows only warnings, never errors or criticals.
        $messages = fn (array $result) => array_map(fn ($e) => $e->message, $result['entries']);
        $this->assertSame(['careful'], $messages($this->reader->read('2026-11-20', 'WARNING')));
        $this->assertSame(['boom'], $messages($this->reader->read('2026-11-20', 'error')));
        $this->assertSame(['first info'], $messages($this->reader->read('2026-11-20', 'INFO')));

        $all = $this->reader->read('2026-11-20', null);
        $this->assertSame(['noise', 'careful', 'boom', 'first info'], $messages($all));
        $this->assertFalse($all['hasNext']);
    }

    public function testSearchMatchesContentAndChannel(): void
    {
        $this->writeLog('2026-11-20', [
            ['08:00:00', 'app', 'ERROR', 'Mailer failed'],
            ['08:01:00', 'security', 'ERROR', 'Bad credentials'],
        ]);

        $this->assertCount(1, $this->reader->read('2026-11-20', null, 'mailer')['entries']);
        $this->assertSame('Bad credentials', $this->reader->read('2026-11-20', null, 'SECURITY')['entries'][0]->message);
    }

    public function testPaginationAcrossChunkBoundaries(): void
    {
        // ~2 MB file: lines get split across the 64 KB read chunks.
        $lines = [];
        for ($i = 0; $i < 6000; ++$i) {
            $lines[] = [sprintf('%02d:%02d:%02d', intdiv($i, 3600), intdiv($i % 3600, 60), $i % 60), 'app', 'ERROR', "entry $i " . str_repeat('x', 300)];
        }
        $this->writeLog('2026-11-20', $lines);

        $page1 = $this->reader->read('2026-11-20', 'ERROR', null, 1, 50);
        $this->assertCount(50, $page1['entries']);
        $this->assertTrue($page1['hasNext']);
        $this->assertStringStartsWith('entry 5999 ', $page1['entries'][0]->message);

        $page3 = $this->reader->read('2026-11-20', 'ERROR', null, 3, 50);
        $this->assertStringStartsWith('entry 5899 ', $page3['entries'][0]->message);

        $last = $this->reader->read('2026-11-20', 'ERROR', null, 120, 50);
        $this->assertCount(50, $last['entries']);
        $this->assertFalse($last['hasNext']);
        $this->assertStringStartsWith('entry 0 ', end($last['entries'])->message);
    }

    public function testContextIsSplitAndPrettyPrinted(): void
    {
        file_put_contents(
            $this->dir . '/prod-2026-11-20.log',
            '[2026-11-20T10:00:00.000000+00:00] request.CRITICAL: Uncaught PHP Exception RuntimeException: "x" at /app/src/A.php line 3 {"exception":"[object] (RuntimeException(code: 0): x)"} []' . "\n"
        );

        $entry = $this->reader->read('2026-11-20', null)['entries'][0];
        $this->assertSame('Uncaught PHP Exception RuntimeException: "x" at /app/src/A.php line 3', $entry->message);
        $this->assertStringContainsString('"exception": "[object] (RuntimeException(code: 0): x)"', $entry->context);
        $this->assertSame('danger', $entry->levelClass());
    }

    public function testSummaryCountsOnlySinceTheGivenTime(): void
    {
        $this->writeLog('2026-11-19', [
            ['22:00:00', 'app', 'ERROR', 'too old'],
            ['23:30:00', 'app', 'ERROR', 'yesterday late'],
        ]);
        $this->writeLog('2026-11-20', [
            ['08:00:00', 'app', 'WARNING', 'warn'],
            ['09:00:00', 'app', 'CRITICAL', 'crit'],
            ['09:30:00', 'app', 'INFO', 'info'],
        ]);

        $summary = $this->reader->summary(new DateTimeImmutable('2026-11-19T23:00:00+00:00'));
        $this->assertSame(2, $summary['errors']);
        $this->assertSame(['WARNING' => 1, 'ERROR' => 1, 'CRITICAL' => 1, 'ALERT' => 0, 'EMERGENCY' => 0], $summary['counts']);
        $this->assertSame(1, $summary['warnings']);
        $this->assertSame(['crit', 'yesterday late'], array_map(fn ($e) => $e->message, $summary['latest']));
    }

    public function testRejectsPathTraversalInDate(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->reader->read('../../etc/passwd')['entries'];
    }

    public function testMissingDayIsEmpty(): void
    {
        $this->assertSame([], $this->reader->read('2020-01-01')['entries']);
    }

    /**
     * @param list<array{string, string, string, string}> $lines [time, channel, level, message]
     */
    private function writeLog(string $date, array $lines): void
    {
        $out = '';
        foreach ($lines as [$time, $channel, $level, $message]) {
            $out .= sprintf("[%sT%s.000000+00:00] %s.%s: %s [] []\n", $date, $time, $channel, $level, $message);
        }
        file_put_contents($this->dir . "/prod-$date.log", $out);
    }
}
