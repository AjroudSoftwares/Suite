<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Mcp\Server;

use AjroudSoftwares\AdminBundle\Mcp\Tool;
use AjroudSoftwares\AdminBundle\Mcp\ToolError;

/**
 * Checks the arguments of a call against the tool's schema (first level), with messages an AI can act on.
 *
 * @internal
 */
final class Arguments
{
    /**
     * @param array<mixed> $arguments
     *
     * @return array<string, mixed>
     *
     * @throws ToolError
     */
    public static function check(Tool $tool, array $arguments): array
    {
        $problems = [];
        $checked = [];
        foreach ($arguments as $name => $value) {
            $schema = $tool->properties[$name] ?? null;
            if ($schema === null) {
                $problems[] = \sprintf('unknown argument "%s"', $name);
                continue;
            }
            if ($value === null && !\in_array($name, $tool->required, true)) {
                continue;
            }
            $types = (array) ($schema['type'] ?? []);
            if (\in_array('string', $types, true) && (\is_int($value) || \is_float($value))) {
                $value = (string) $value; // ids are often sent as numbers
            }
            $choices = $schema['enum'] ?? null;
            if ($types !== [] && !array_any($types, static fn (mixed $type): bool => self::is($type, $value))) {
                $problems[] = \sprintf('"%s" must be of type %s', $name, implode(' or ', array_filter($types, \is_string(...))));
            } elseif (\is_array($choices) && !\in_array($value, $choices, true)) {
                $problems[] = \sprintf('"%s" must be one of %s', $name, json_encode($choices, \JSON_UNESCAPED_UNICODE));
            }
            $checked[(string) $name] = $value;
        }
        foreach ($tool->required as $name) {
            if (!\array_key_exists($name, $arguments)) {
                $problems[] = \sprintf('"%s" is required', $name);
            }
        }
        if ($problems !== []) {
            throw new ToolError(\sprintf('Wrong arguments for %s: %s. Accepted: %s.', $tool->name, implode('; ', $problems), implode(', ', array_keys($tool->properties)) ?: 'none'));
        }

        return $checked;
    }

    private static function is(mixed $type, mixed $value): bool
    {
        return match ($type) {
            'string' => \is_string($value),
            'integer' => \is_int($value),
            'number' => \is_int($value) || \is_float($value),
            'boolean' => \is_bool($value),
            'array' => \is_array($value) && array_is_list($value),
            'object' => \is_array($value) && ($value === [] || !array_is_list($value)),
            'null' => $value === null,
            default => true,
        };
    }
}
