<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Import;

/**
 * The transformation rules of an import field, applied in order to the cell before it is read: steps separated by
 * "|", each `name` or `name:argument`, e.g. `trim | map:Oui=>1;Non=>0 | multiply:0.01`. `find:field` is not a
 * transformation: it names the field a related record is looked up by (ValueReader).
 *
 * @internal
 */
final class ValueTransformer
{
    /** Rule names, with an example; shown as help in the import page. */
    public const array RULES = [
        'trim' => 'trim',
        'upper' => 'upper',
        'lower' => 'lower',
        'capitalize' => 'capitalize',
        'digits' => 'digits',
        'replace' => 'replace:-=>/',
        'regex' => 'regex:^INV-=>',
        'map' => 'map:Oui=>1;Non=>0;*=>0',
        'default' => 'default:TND',
        'prefix' => 'prefix:FR-',
        'suffix' => 'suffix: TND',
        'append' => 'append:City=>,\s',
        'part' => 'part: =>1',
        'multiply' => 'multiply:0.01',
        'divide' => 'divide:100',
        'date' => 'date:m/d/Y',
        'find' => 'find:email',
    ];

    /**
     * @return list<array{0: string, 1: string}> [name, argument] per step
     *
     * @throws \InvalidArgumentException on an unknown rule or a missing argument
     */
    public static function parse(string $rules): array
    {
        $steps = [];
        foreach (explode('|', $rules) as $step) {
            $step = trim($step);
            if ($step === '') {
                continue;
            }
            [$name, $argument] = str_contains($step, ':') ? explode(':', $step, 2) : [$step, ''];
            $name = strtolower(trim($name));
            if (!isset(self::RULES[$name])) {
                throw new \InvalidArgumentException(\sprintf('Unknown rule "%s".', $name));
            }
            if ($argument === '' && str_contains(self::RULES[$name], ':') && $name !== 'default') {
                throw new \InvalidArgumentException(\sprintf('The rule "%s" needs an argument, e.g. %s.', $name, self::RULES[$name]));
            }
            $steps[] = [$name, $argument];
        }

        return $steps;
    }

    /** The field a related record is looked up by (`find:field`), or null. */
    public static function lookup(string $rules): ?string
    {
        foreach (self::parse($rules) as [$name, $argument]) {
            if ($name === 'find') {
                return trim($argument);
            }
        }

        return null;
    }

    /**
     * Applies the rules to a cell.
     *
     * @param array<string, string> $row the whole line, by column title (for append)
     *
     * @throws \UnexpectedValueException when a step cannot read the value (a date in another format, a number)
     */
    public static function apply(string $value, string $rules, array $row = []): string
    {
        foreach (self::parse($rules) as [$name, $argument]) {
            [$left, $right] = str_contains($argument, '=>') ? explode('=>', $argument, 2) : [$argument, ''];
            $value = match ($name) {
                'trim' => trim($value),
                'upper' => mb_strtoupper($value),
                'lower' => mb_strtolower($value),
                'capitalize' => mb_convert_case(mb_strtolower($value), \MB_CASE_TITLE),
                'digits' => preg_replace('/\D/u', '', $value) ?? $value,
                'replace' => str_replace($left, $right, $value),
                'regex' => self::regex($left, $right, $value),
                'map' => self::map($argument, $value),
                'default' => $value === '' ? $argument : $value,
                'prefix' => $value === '' ? '' : $argument . $value,
                'suffix' => $value === '' ? '' : $value . $argument,
                'append' => self::append($value, $row[trim($left)] ?? '', str_contains($argument, '=>') ? $right : ' '),
                'part' => self::part($value, $left, (int) $right),
                'multiply' => self::scale($value, (float) str_replace(',', '.', $argument), false),
                'divide' => self::scale($value, (float) str_replace(',', '.', $argument), true),
                'date' => self::date($value, $argument),
                default => $value, // find: read by ValueReader
            };
        }

        return $value;
    }

    private static function regex(string $pattern, string $replacement, string $value): string
    {
        $result = @preg_replace('~' . str_replace('~', '\~', $pattern) . '~u', $replacement, $value);

        return \is_string($result) ? $result : throw new \UnexpectedValueException(\sprintf('Invalid pattern "%s".', $pattern));
    }

    /** `A=>1;B=>2;*=>3`: compared without case and spaces; `*` is the value for everything else (else unchanged). */
    private static function map(string $argument, string $value): string
    {
        $other = null;
        foreach (explode(';', $argument) as $pair) {
            [$from, $to] = str_contains($pair, '=>') ? explode('=>', $pair, 2) : [$pair, ''];
            if (trim($from) === '*') {
                $other = trim($to);
            } elseif (mb_strtolower(trim($from)) === mb_strtolower(trim($value))) {
                return trim($to);
            }
        }

        return $other ?? $value;
    }

    private static function append(string $value, string $other, string $separator): string
    {
        $separator = strtr($separator, ['\\n' => "\n", '\\s' => ' ']); // a rule's spaces at the end are trimmed: \s keeps one

        return $value === '' || $other === '' ? $value . $other : $value . $separator . $other;
    }

    /** Part N (from 1; negative from the end) of the value split by the separator; empty when there is none. */
    private static function part(string $value, string $separator, int $position): string
    {
        $parts = $separator === '' ? [$value] : explode($separator, $value);
        $parts = array_values(array_filter(array_map(trim(...), $parts), static fn (string $part): bool => $part !== ''));
        $index = $position > 0 ? $position - 1 : \count($parts) + $position;

        return $parts[$index] ?? '';
    }

    private static function scale(string $value, float $factor, bool $divide): string
    {
        if ($value === '') {
            return '';
        }
        $number = ValueReader::number($value);
        if ($number === false || ($divide && $factor == 0.0)) {
            throw new \UnexpectedValueException($value);
        }
        $result = $divide ? (float) $number / $factor : (float) $number * $factor;

        return rtrim(rtrim(number_format($result, 6, '.', ''), '0'), '.');
    }

    /** A date written in the given format (PHP date letters, e.g. m/d/Y), as Y-m-d (H:i when the format has hours). */
    private static function date(string $value, string $format): string
    {
        if ($value === '') {
            return '';
        }
        $date = \DateTimeImmutable::createFromFormat('!' . trim($format), $value);
        if ($date === false) {
            throw new \UnexpectedValueException($value);
        }

        return $date->format(preg_match('/[GgHhis]/', $format) === 1 ? 'Y-m-d H:i' : 'Y-m-d');
    }
}
