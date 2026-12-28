<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\TwoFactor;

/**
 * Draws a text as a QR code (ISO/IEC 18004), only as much of the standard as an otpauth:// address needs: bytes, error
 * correction L, versions 1 to 10 (271 bytes), mask 0. Written here because the bundle adds no package.
 *
 * @internal
 */
final class QrCode
{
    /** Version => error correction codewords per block, then the data codewords of each block. */
    private const array BLOCKS = [
        1 => [7, [19]], 2 => [10, [34]], 3 => [15, [55]], 4 => [20, [80]], 5 => [26, [108]],
        6 => [18, [68, 68]], 7 => [20, [78, 78]], 8 => [24, [97, 97]], 9 => [30, [116, 116]], 10 => [18, [68, 68, 69, 69]],
    ];
    /** Centres of the alignment patterns. */
    private const array ALIGNMENT = [1 => [], 2 => [6, 18], 3 => [6, 22], 4 => [6, 26], 5 => [6, 30], 6 => [6, 34], 7 => [6, 22, 38], 8 => [6, 24, 42], 9 => [6, 26, 46], 10 => [6, 28, 50]];
    /** Error correction L, mask 0, with its own correction bits. */
    private const int FORMAT = 0b111011111000100;

    /** @var array<int, array<int, bool>> dark modules by row and column; a module not set yet is free */
    private array $modules = [];

    private function __construct(private readonly int $version, private readonly int $size)
    {
    }

    /** An <svg>, or null when the text is too long. */
    public static function svg(string $text, string $label): ?string
    {
        $rows = self::matrix($text);
        if ($rows === null) {
            return null;
        }
        $path = '';
        foreach ($rows as $y => $row) {
            foreach ($row as $x => $dark) {
                $path .= $dark ? \sprintf('M%d %dh1v1h-1z', $x + 4, $y + 4) : '';
            }
        }
        $size = \count($rows) + 8; // four light modules around it

        return \sprintf('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 %1$d %1$d" role="img" aria-label="%2$s" shape-rendering="crispEdges"><path fill="#fff" d="M0 0h%1$dv%1$dH0z"/><path fill="#000" d="%3$s"/></svg>', $size, htmlspecialchars($label), $path);
    }

    /** @return list<list<bool>>|null dark modules, row by row */
    public static function matrix(string $text): ?array
    {
        foreach (self::BLOCKS as $version => [, $blocks]) {
            if (array_sum($blocks) * 8 >= 4 + ($version < 10 ? 8 : 16) + 8 * \strlen($text)) {
                $code = new self($version, 17 + 4 * $version);
                $code->drawPatterns();
                $code->drawData($code->codewords($text));
                $rows = [];
                for ($y = 0; $y < $code->size; ++$y) {
                    $row = $code->modules[$y];
                    ksort($row);
                    $rows[] = array_values($row);
                }

                return $rows;
            }
        }

        return null;
    }

    /**
     * Reed-Solomon codewords that let a reader repair a block.
     *
     * @param list<int> $data
     *
     * @return list<int>
     */
    public static function correction(array $data, int $count): array
    {
        $generator = [1];
        for ($i = 0; $i < $count; ++$i) {
            $next = array_fill(0, \count($generator) + 1, 0);
            foreach ($generator as $j => $factor) {
                $next[$j] ^= $factor;
                $next[$j + 1] ^= self::multiply($factor, self::power($i));
            }
            $generator = $next;
        }
        $rest = [...$data, ...array_fill(0, $count, 0)];
        foreach (array_keys($data) as $i) {
            $lead = $rest[$i];
            foreach ($generator as $j => $factor) {
                $rest[$i + $j] = ($rest[$i + $j] ?? 0) ^ self::multiply($factor, $lead);
            }
        }

        return \array_slice($rest, \count($data));
    }

    /** @return list<int> data and correction, interleaved */
    private function codewords(string $text): array
    {
        [$count, $sizes] = self::BLOCKS[$this->version];
        $capacity = array_sum($sizes);
        $bits = '0100' . str_pad(decbin(\strlen($text)), $this->version < 10 ? 8 : 16, '0', \STR_PAD_LEFT);
        foreach (str_split($text) as $byte) {
            $bits .= str_pad(decbin(\ord($byte)), 8, '0', \STR_PAD_LEFT);
        }
        $bits .= str_repeat('0', min(4, $capacity * 8 - \strlen($bits)));
        $bits .= str_repeat('0', (8 - \strlen($bits) % 8) % 8);
        $data = array_map(static fn (string $byte): int => (int) bindec($byte), str_split($bits, 8));
        for ($i = 0; \count($data) < $capacity; ++$i) {
            $data[] = $i % 2 === 0 ? 0xEC : 0x11;
        }
        $blocks = [];
        $corrections = [];
        $offset = 0;
        foreach ($sizes as $size) {
            $blocks[] = $block = \array_slice($data, $offset, $size);
            $corrections[] = self::correction($block, $count);
            $offset += $size;
        }
        $all = [];
        foreach ([[$blocks, max($sizes)], [$corrections, $count]] as [$parts, $length]) {
            for ($i = 0; $i < $length; ++$i) {
                foreach ($parts as $part) {
                    if (isset($part[$i])) {
                        $all[] = $part[$i];
                    }
                }
            }
        }

        return $all;
    }

    private function drawPatterns(): void
    {
        $last = $this->size - 1;
        foreach ([[3, 3], [$last - 3, 3], [3, $last - 3]] as [$row, $column]) {
            for ($y = -4; $y <= 4; ++$y) {
                for ($x = -4; $x <= 4; ++$x) {
                    $distance = max(abs($x), abs($y));
                    $this->set($row + $y, $column + $x, $distance !== 2 && $distance !== 4);
                }
            }
        }
        for ($i = 8; $i <= $last - 8; ++$i) {
            $this->set(6, $i, $i % 2 === 0);
            $this->set($i, 6, $i % 2 === 0);
        }
        foreach (self::ALIGNMENT[$this->version] as $row) {
            foreach (self::ALIGNMENT[$this->version] as $column) {
                if (($row === 6 && ($column === 6 || $column === $last - 6)) || ($row === $last - 6 && $column === 6)) {
                    continue; // a finder pattern is there
                }
                for ($y = -2; $y <= 2; ++$y) {
                    for ($x = -2; $x <= 2; ++$x) {
                        $this->set($row + $y, $column + $x, max(abs($x), abs($y)) !== 1);
                    }
                }
            }
        }
        $this->drawFormat($last);
        if ($this->version >= 7) {
            $rest = $this->version;
            for ($i = 0; $i < 12; ++$i) {
                $rest = ($rest << 1) ^ (($rest >> 11) * 0x1F25);
            }
            $bits = $this->version << 12 | $rest;
            for ($i = 0; $i < 18; ++$i) {
                $dark = ($bits >> $i & 1) === 1;
                $this->set(intdiv($i, 3), $last - 10 + $i % 3, $dark);
                $this->set($last - 10 + $i % 3, intdiv($i, 3), $dark);
            }
        }
    }

    private function drawFormat(int $last): void
    {
        for ($i = 0; $i < 15; ++$i) {
            $dark = (self::FORMAT >> $i & 1) === 1;
            // Beside the top left finder pattern.
            [$row, $column] = match (true) {
                $i < 6 => [$i, 8],
                $i < 8 => [$i + 1, 8],
                $i === 8 => [8, 7],
                default => [8, 14 - $i],
            };
            $this->set($row, $column, $dark);
            // Again, shared between the two others.
            $i < 8 ? $this->set(8, $last - $i, $dark) : $this->set($last - 14 + $i, 8, $dark);
        }
        $this->set($last - 7, 8, true);
    }

    /** @param list<int> $codewords */
    private function drawData(array $codewords): void
    {
        $bit = 0;
        $total = \count($codewords) * 8;
        $upwards = true;
        for ($right = $this->size - 1; $right > 0; $right -= 2) {
            if ($right === 6) {
                $right = 5; // the timing pattern's column
            }
            for ($i = 0; $i < $this->size; ++$i) {
                $y = $upwards ? $this->size - 1 - $i : $i;
                foreach ([$right, $right - 1] as $x) {
                    if (isset($this->modules[$y][$x])) {
                        continue;
                    }
                    $dark = $bit < $total && ($codewords[intdiv($bit, 8)] >> (7 - $bit % 8) & 1) === 1;
                    ++$bit;
                    $this->modules[$y][$x] = $dark !== (($x + $y) % 2 === 0);
                }
            }
            $upwards = !$upwards;
        }
    }

    private function set(int $row, int $column, bool $dark): void
    {
        if ($row >= 0 && $column >= 0 && $row < $this->size && $column < $this->size) {
            $this->modules[$row][$column] = $dark;
        }
    }

    private static function power(int $exponent): int
    {
        $value = 1;
        for ($i = 0; $i < $exponent; ++$i) {
            $value = self::multiply($value, 2);
        }

        return $value;
    }

    /** In the field of 256 elements QR codes use. */
    private static function multiply(int $a, int $b): int
    {
        $product = 0;
        for ($i = 7; $i >= 0; --$i) {
            $product = ($product << 1) ^ (($product >> 7) * 0x11D);
            $product ^= ($b >> $i & 1) * $a;
        }

        return $product;
    }
}
