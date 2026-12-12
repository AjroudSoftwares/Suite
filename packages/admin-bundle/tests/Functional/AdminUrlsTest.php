<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Tests\Functional;

use AjroudSoftwares\AdminBundle\Routing\AdminUrls;
use App\Entity\Category;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

final class AdminUrlsTest extends KernelTestCase
{
    public function testUrlsByNameAndByRecord(): void
    {
        $urls = static::getContainer()->get(AdminUrls::class);
        \assert($urls instanceof AdminUrls);

        $this->assertSame('/admin/article', $urls->generate('article'));
        $this->assertSame('/admin/article/7/edit', $urls->generate('article', 'edit', 7));
        $this->assertSame('/admin/category/3', $urls->forRecord(Category::class, 'detail', 3));
        $this->assertNull($urls->forRecord(\stdClass::class, 'edit', 1));
        $this->assertSame('http://localhost/admin/article/new', $urls->generate('article', 'new', referenceType: UrlGeneratorInterface::ABSOLUTE_URL));
    }
}
