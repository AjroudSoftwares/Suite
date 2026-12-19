<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Tests\Unit;

use AjroudSoftwares\AdminBundle\Field\Field;
use AjroudSoftwares\AdminBundle\Field\FieldType;
use AjroudSoftwares\AdminBundle\Field\Page;
use AjroudSoftwares\AdminBundle\Resource\ResourceMetadata;
use PHPUnit\Framework\TestCase;

final class ResourceMetadataTest extends TestCase
{
    public function testAnAdminHasAMenuEntryUnlessItSaysOtherwise(): void
    {
        $data = ['name' => 'line', 'entity' => \stdClass::class, 'label' => 'Lines', 'singular' => 'line', 'icon' => null, 'group' => null, 'role' => null, 'order' => 0, 'serviceId' => 'app.line_admin', 'actions' => []];

        $this->assertTrue(ResourceMetadata::fromArray($data)->menu, 'containers compiled before the option keep their entries');
        $this->assertFalse(ResourceMetadata::fromArray(['menu' => false] + $data)->menu);
    }

    public function testALongTextFieldCanBeListed(): void
    {
        $this->assertFalse((new Field('notes', FieldType::Textarea))->isOn(Page::Index), 'left out of lists by default');
        $this->assertTrue((new Field('notes', FieldType::Textarea))->showOnIndex()->isOn(Page::Index));
    }
}
