<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Suite;
use PHPUnit\Framework\TestCase;

/**
 * Enterprise modules require `ajroud-suite/core` at least as recent as the version they were built with: the root
 * composer.json provides it, so it must move with App\Suite::VERSION or buyers cannot install the new modules.
 */
final class SuiteVersionTest extends TestCase
{
    public function testComposerProvidesTheCoreVersion(): void
    {
        $composer = json_decode((string) file_get_contents(\dirname(__DIR__, 2) . '/composer.json'), true, flags: JSON_THROW_ON_ERROR);

        $this->assertSame(Suite::VERSION, $composer['provide']['ajroud-suite/core'] ?? null, 'bump composer.json "provide" with App\Suite::VERSION, then composer update --lock');
    }
}
