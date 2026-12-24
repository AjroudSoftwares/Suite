<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Tests\Unit;

use AjroudSoftwares\AdminBundle\Field\Field;
use AjroudSoftwares\AdminBundle\Field\FieldType;
use AjroudSoftwares\AdminBundle\Field\Page;
use PHPUnit\Framework\TestCase;

final class FieldPathTest extends TestCase
{
    public function testAFieldReadsItsNameUnlessGivenAPath(): void
    {
        $plain = new Field('sector', FieldType::Text);
        $this->assertSame('sector', $plain->getPath());
        $this->assertFalse($plain->hasPath());

        $keyed = (new Field('custom_sector', FieldType::Text))->hideOnForm()->path('extra[sector]');
        $this->assertSame('extra[sector]', $keyed->getPath());
        $this->assertTrue($keyed->isOnForm(true), 'a path makes an unmapped (guessed read-only) field editable');
    }

    public function testAPathFieldHasNoColumnToQuery(): void
    {
        $field = (new Field('custom_size', FieldType::Choice))->choices(['S' => 'S'])->path('extra[size]')
            ->sortable()->searchable()->filterable()->editableInList();

        $this->assertFalse($field->isSortable());
        $this->assertFalse($field->isSearchable());
        $this->assertFalse($field->isFilterable());
        $this->assertFalse($field->isOn(Page::Filter));
        $this->assertFalse($field->isEditableInList());
        $this->assertTrue($field->isOn(Page::Index));
    }
}
