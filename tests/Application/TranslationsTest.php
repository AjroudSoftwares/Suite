<?php

declare(strict_types=1);

namespace App\Tests\Application;

use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Yaml\Yaml;

/** Every text of the product exists in every language, with the same placeholders. */
class TranslationsTest extends KernelTestCase
{
    /** Ours alone, never sold: in the languages of our site. */
    private const array INTERNAL = ['licensing', 'products', 'website'];

    /** @return iterable<string, array{string}> */
    public static function files(): iterable
    {
        $root = \dirname(__DIR__, 2);
        foreach (glob($root . '/{translations,packages/admin-bundle/translations,modules/*/translations}/*.en.y*ml', \GLOB_BRACE) ?: [] as $file) {
            if (!\in_array(basename(\dirname($file, 2)), self::INTERNAL, true)) {
                yield substr($file, \strlen($root) + 1) => [$file];
            }
        }
    }

    #[DataProvider('files')]
    public function testEveryLanguageHasEveryText(string $english): void
    {
        $texts = self::texts($english);
        foreach ((array) static::getContainer()->getParameter('kernel.enabled_locales') as $locale) {
            $translated = self::texts(preg_replace('/\.en\.(ya?ml)$/', ".$locale.\$1", $english) ?? '');
            $this->assertSame([], array_diff_key($texts, $translated), "missing in $locale");
            $this->assertSame([], array_diff_key($translated, $texts), "only in $locale");
            foreach ($texts as $key => $text) {
                $this->assertSame($text === '', $translated[$key] === '', "$key in $locale");
                $this->assertSame(self::placeholders($text), self::placeholders($translated[$key]), "$key in $locale");
            }
        }
    }

    /** @return array<string, string> */
    private static function texts(string $file): array
    {
        self::assertFileExists($file);
        $texts = [];
        $walk = static function (array $node, string $prefix) use (&$walk, &$texts): void {
            foreach ($node as $key => $value) {
                \is_array($value) ? $walk($value, "$prefix$key.") : $texts["$prefix$key"] = (string) $value;
            }
        };
        $walk((array) Yaml::parseFile($file), '');

        return $texts;
    }

    /** @return list<string> */
    private static function placeholders(string $text): array
    {
        preg_match_all('/%[a-zA-Z_]+%/', $text, $matches);
        $found = array_unique($matches[0]);
        sort($found);

        return $found;
    }
}
