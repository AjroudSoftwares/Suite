<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Tests\Unit;

use AjroudSoftwares\AdminBundle\Publishing\TextDiff;
use PHPUnit\Framework\TestCase;

final class TextDiffTest extends TestCase
{
    public function testWords(): void
    {
        $this->assertSame([['same', 'The '], ['removed', 'old'], ['added', 'new'], ['same', ' text']], TextDiff::compare('The old text', 'The new text'));
        $this->assertSame([['same', 'كتاب '], ['removed', 'قديم'], ['added', 'جديد']], TextDiff::compare('كتاب قديم', 'كتاب جديد'));
        $this->assertSame([['added', 'All new']], TextDiff::compare('', 'All new'));
        $this->assertSame([], TextDiff::compare('', ''));
        $this->assertSame([['same', 'a a']], TextDiff::compare('a a', 'a a'));
        $this->assertSame([['same', 'a'], ['added', ' a']], TextDiff::compare('a', 'a a'));
    }

    public function testBothTextsCanBeReadBack(): void
    {
        $before = "One two three.\nFour five six seven.";
        $after = "One three two.\n\nFour six eight.";
        foreach (['added' => $before, 'removed' => $after] as $skipped => $text) {
            $kept = array_filter(TextDiff::compare($before, $after), static fn (array $part): bool => $part[0] !== $skipped);
            $this->assertSame($text, implode('', array_column($kept, 1)));
        }
    }

    public function testLongTextsStayQuick(): void
    {
        $before = implode(' ', array_map(static fn (int $i): string => 'a' . $i, range(1, 20_000)));
        $after = implode(' ', array_map(static fn (int $i): string => 'b' . $i, range(1, 20_000)));
        $this->assertSame([['removed', $before], ['added', $after]], TextDiff::compare($before, $after));
    }
}
