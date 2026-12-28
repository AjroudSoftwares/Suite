<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Tests\Unit;

use PHPUnit\Framework\TestCase;

/** One stylesheet serves both directions, so it never says left or right (design rule 6 of AGENTS.md). */
final class LogicalCssTest extends TestCase
{
    public function testNothingIsTiedToOneDirection(): void
    {
        $root = \dirname(__DIR__, 2);
        $css = (string) preg_replace('#/\*.*?\*/#s', '', (string) file_get_contents("$root/assets/admin.css"));
        preg_match_all('/[^{};]*(?<![\w-])(?:(?:margin|padding|border)-(?:left|right)|left|right|text-align:\s*(?:left|right)|float:\s*(?:left|right)|border-(?:top|bottom)-(?:left|right)-radius)\s*[:;][^;}]*/', $css, $found);
        $this->assertSame([], array_values(array_filter(array_map(trim(...), $found[0]), static fn (string $rule): bool => !str_contains($rule, '/* physical */'))));

        $templates = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator("$root/templates", \FilesystemIterator::SKIP_DOTS)) as $file) {
            \assert($file instanceof \SplFileInfo);
            if (preg_match('/["\s](?:m|p)[lr]-(?:\d|auto)|["\s](?:text|float)-(?:left|right)\b|style="[^"]*(?:left|right)/', (string) file_get_contents($file->getPathname())) === 1) {
                $templates[] = $file->getFilename();
            }
        }
        $this->assertSame([], $templates);
    }
}
