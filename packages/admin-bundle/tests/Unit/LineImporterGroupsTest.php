<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Tests\Unit;

use AjroudSoftwares\AdminBundle\Import\LineImporter;
use PHPUnit\Framework\TestCase;

/** Rows → documents: same key together (even apart), empty key continues the document above, no key column = one each. */
final class LineImporterGroupsTest extends TestCase
{
    public function testGroupsRowsByTheDocumentKey(): void
    {
        $header = ['Number', 'Item'];
        $rows = [['F-1', 'a'], ['', 'b'], ['F-2', 'c'], ['F-1', 'd'], ['', 'e']];
        $groups = LineImporter::groups($header, $rows, 'Number');

        $this->assertSame([[2, 3, 5, 6], [4]], array_map(array_keys(...), $groups), 'file line numbers; F-1 again on line 5, and the empty key after it joins F-1');
        $this->assertSame('b', $groups[0][3]['Item']);

        $this->assertCount(5, LineImporter::groups($header, $rows, null), 'no key column: one document per row');
        $this->assertSame([[2], [3]], array_map(array_keys(...), LineImporter::groups($header, [['', 'a'], ['', 'b']], 'Number')), 'empty keys before any document: one each');
    }
}
