<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Tests\Unit;

use AjroudSoftwares\AdminBundle\Datagrid\ColumnValue;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class ColumnValueTest extends TestCase
{
    #[TestWith(['12', 'integer', true])]
    #[TestWith(['3 rivers', 'integer', false])]
    #[TestWith(['99999999999', 'integer', false])]
    #[TestWith(['99999999999', 'bigint', true])]
    #[TestWith(['', 'integer', false])]
    #[TestWith(['1.5', 'integer', false])]
    #[TestWith(['1.5', 'decimal', true])]
    #[TestWith(['abc', 'float', false])]
    #[TestWith(['018f3b1e-7c2a-7d10-9a51-0242ac120002', 'guid', true])]
    #[TestWith(['018f3b1e', 'guid', false])]
    #[TestWith(['anything', 'string', true])]
    #[TestWith(['anything', null, true])]
    public function testFits(string $value, ?string $type, bool $fits): void
    {
        $this->assertSame($fits, ColumnValue::fits($value, $type));
    }
}
