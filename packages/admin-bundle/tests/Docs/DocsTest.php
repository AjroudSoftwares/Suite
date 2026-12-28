<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Tests\Docs;

use AjroudSoftwares\AdminBundle\Tools\DocsGenerator;
use AjroudSoftwares\AdminBundle\Twig\AdminExtension;
use AjroudSoftwares\AdminBundle\Twig\CrudExtension;
use AjroudSoftwares\AdminBundle\Twig\PublishingExtension;
use AjroudSoftwares\AdminBundle\Twig\ContentExtension;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Twig\Environment;

/** Keeps the documentation true (decision 0006): generated files current, public API documented. */
final class DocsTest extends KernelTestCase
{
    private const string ROOT = __DIR__ . '/../..';

    public function testGeneratedFilesAreCurrentAndPagesValid(): void
    {
        $generator = new DocsGenerator(self::ROOT);
        foreach ($generator->build() as $path => $expected) {
            $actual = str_replace("\r\n", "\n", (string) @file_get_contents(self::ROOT . '/' . $path));
            $this->assertSame($expected, $actual, $path . ' is out of date: run php bin/docs-generate');
        }
        $this->assertSame([], $generator->errors());
    }

    public function testEveryTwigFunctionIsDocumented(): void
    {
        $page = str_replace("\r\n", "\n", (string) file_get_contents(self::ROOT . '/docs/reference/twig-functions.md'));
        self::bootKernel();
        $twig = self::getContainer()->get('twig');
        $this->assertInstanceOf(Environment::class, $twig);
        foreach ([AdminExtension::class, CrudExtension::class, PublishingExtension::class, ContentExtension::class] as $class) {
            foreach ($twig->getExtension($class)->getFunctions() as $function) {
                $this->assertMatchesRegularExpression('/^#{2,3} ' . preg_quote($function->getName(), '/') . '$/m', $page, $function->getName() . ' needs a section in docs/reference/twig-functions.md');
            }
        }
    }

    public function testEveryClassIsDocumentedOrInternal(): void
    {
        $page = str_replace("\r\n", "\n", (string) file_get_contents(self::ROOT . '/docs/reference/php-api.md'));
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(self::ROOT . '/src', \FilesystemIterator::SKIP_DOTS));
        $checked = 0;
        foreach ($iterator as $file) {
            \assert($file instanceof \SplFileInfo);
            $source = (string) file_get_contents($file->getPathname());
            if (!preg_match('/^namespace (.+);/m', $source, $ns) || !preg_match('/^(?:final |abstract |readonly )*(?:class|interface|enum|trait) (\w+)/m', $source, $class)) {
                continue;
            }
            $fqcn = $ns[1] . '\\' . $class[1];
            $docblock = (string) (new \ReflectionClass($fqcn))->getDocComment();
            $this->assertTrue(
                str_contains($docblock, '@internal') || str_contains($page, '`' . $fqcn . '`'),
                $fqcn . ' must be documented in docs/reference/php-api.md or marked @internal',
            );
            ++$checked;
        }
        $this->assertGreaterThan(5, $checked);
    }
}
