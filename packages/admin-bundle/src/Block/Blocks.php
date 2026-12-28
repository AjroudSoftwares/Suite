<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Block;

use Symfony\Component\HtmlSanitizer\HtmlSanitizerInterface;

/**
 * Reads and cleans the text a blocks field stores: [{"type": "quote", "text": "...", "author": "..."}].
 *
 * @internal
 */
final readonly class Blocks
{
    public function __construct(private HtmlSanitizerInterface $sanitizer)
    {
    }

    /** @return list<array{type: string}&array<string, string>> what can be read of it; nothing when it is not blocks */
    public static function read(?string $text): array
    {
        $items = json_decode($text ?? '', true);
        $blocks = [];
        foreach (\is_array($items) ? $items : [] as $item) {
            if (!\is_array($item) || !\is_string($item['type'] ?? null)) {
                continue;
            }
            $block = [];
            foreach ($item as $name => $value) {
                if ($name !== 'type' && \is_string($name) && \is_string($value)) {
                    $block[$name] = $value;
                }
            }
            $blocks[] = ['type' => $item['type']] + $block;
        }

        return $blocks;
    }

    /**
     * What is saved: known types and fields, clean HTML, empty blocks left out.
     *
     * @param list<BlockType> $types
     *
     * @throws \InvalidArgumentException with a message for a developer or an AI app
     */
    public function clean(string $text, array $types): ?string
    {
        if (trim($text) === '') {
            return null;
        }
        $items = json_decode($text, true);
        if (!\is_array($items) || !array_is_list($items)) {
            throw new \InvalidArgumentException('Blocks must be a JSON list of objects.');
        }
        $known = array_column($types, null, 'name');
        $blocks = [];
        foreach ($items as $item) {
            $name = \is_array($item) ? $item['type'] ?? null : null;
            $type = \is_string($name) ? $known[$name] ?? null : null;
            if ($type === null) {
                throw new \InvalidArgumentException(\sprintf('Each block needs a "type" among: %s.', implode(', ', array_keys($known))));
            }
            $block = $this->values($type, (array) $item);
            $choices = array_filter($type->fields, \is_array(...));
            if (array_diff_key($block, $choices) !== []) {
                $blocks[] = ['type' => $type->name] + $block;
            }
        }

        return $blocks === [] ? null : json_encode($blocks, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES);
    }

    /** For comparisons and lists. */
    public static function plainText(?string $text): string
    {
        $lines = [];
        foreach (self::read($text) as $block) {
            $lines[] = implode("\n", array_map(static fn (string $value): string => trim(html_entity_decode(strip_tags($value))), array_diff_key($block, ['type' => 1, 'kind' => 1])));
        }

        return implode("\n\n", $lines);
    }

    /**
     * @param array<mixed> $item
     *
     * @return array<string, string>
     */
    private function values(BlockType $type, array $item): array
    {
        $values = [];
        foreach ($type->fields as $name => $kind) {
            $value = \is_scalar($item[$name] ?? null) ? trim(str_replace("\r\n", "\n", (string) $item[$name])) : '';
            if ($kind === BlockType::RICH_TEXT) {
                $value = trim($this->sanitizer->sanitize($value));
            } elseif (\is_array($kind) && !isset($kind[$value])) {
                $value = (string) array_key_first($kind);
            } elseif ($kind === BlockType::URL && $value !== '' && preg_match('#^(https?://|/(?!/))#i', $value) !== 1) {
                throw new \InvalidArgumentException(\sprintf('"%s" is not a web address (https://…) or a path of this site (/…).', mb_substr($value, 0, 100)));
            }
            if ($value !== '') {
                $values[$name] = $value;
            }
        }

        return $values;
    }
}
