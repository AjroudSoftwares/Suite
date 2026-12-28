<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Block;

/**
 * One kind of content block: its name, its label and its inputs. Shown on the site and in the admin by the template
 * blocks/<name>.html.twig. See docs/how-to/content-blocks.md.
 */
final readonly class BlockType
{
    /** The kinds of input. */
    public const string TEXT = 'text';
    public const string LONG_TEXT = 'textarea';
    public const string RICH_TEXT = 'html';
    public const string URL = 'url';

    /**
     * @param string                                      $name   lower case letters, digits and "_"
     * @param string                                      $label  text or translation key
     * @param array<string, string|array<string, string>> $fields name => kind of input (a constant above), or choices (value => label)
     * @param array<string, string>                       $labels name => label of the input, text or translation key; the name by default
     */
    public function __construct(public string $name, public string $label, public array $fields, public array $labels = [])
    {
        if (preg_match('/^[a-z][a-z0-9_]*$/', $name) !== 1 || $fields === [] || isset($fields['type'])) {
            throw new \InvalidArgumentException(\sprintf('The block type "%s" needs a name in lower case letters, and fields not named "type".', $name));
        }
    }

    /** @return list<self> text, quote, callout and reference */
    public static function builtIn(): array
    {
        return [self::text(), self::quote(), self::callout(), self::reference()];
    }

    public static function text(): self
    {
        return self::own('text', ['html' => self::RICH_TEXT]);
    }

    public static function quote(): self
    {
        return self::own('quote', ['text' => self::LONG_TEXT, 'author' => self::TEXT, 'source' => self::TEXT]);
    }

    public static function callout(): self
    {
        return self::own('callout', ['kind' => ['note' => 'blocks.kind.note', 'tip' => 'blocks.kind.tip', 'warning' => 'blocks.kind.warning'], 'title' => self::TEXT, 'text' => self::LONG_TEXT]);
    }

    public static function reference(): self
    {
        return self::own('reference', ['title' => self::TEXT, 'url' => self::URL, 'text' => self::LONG_TEXT]);
    }

    /** @param array<string, string|array<string, string>> $fields */
    private static function own(string $name, array $fields): self
    {
        return new self($name, 'blocks.type.' . $name, $fields, array_combine(array_keys($fields), array_map(static fn (string $field): string => 'blocks.field.' . $field, array_keys($fields))));
    }
}
