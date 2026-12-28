<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Editing;

use AjroudSoftwares\AdminBundle\Form\FormValues;
use Symfony\Component\Form\FormInterface;

/**
 * What a record looked like when its form was opened: a short hash for each input, carried by the form itself, so that
 * nothing has to be stored for a page somebody only looks at.
 *
 * @internal
 */
final readonly class FormVersion
{
    /** @param array<string, string> $hashes by input */
    private function __construct(public array $hashes)
    {
    }

    /** @param FormInterface<object> $form not submitted */
    public static function of(FormInterface $form): self
    {
        $hashes = [];
        foreach ($form as $input => $child) {
            if (!FormValues::isSecret($child) && !FormValues::isFile($child)) {
                $hashes[(string) $input] = self::hash(FormValues::of($child));
            }
        }

        return new self($hashes);
    }

    public static function read(string $text): ?self
    {
        $hashes = json_decode($text, true);

        if (!\is_array($hashes) || $hashes === []) {
            return null;
        }
        $known = [];
        foreach ($hashes as $input => $hash) {
            if (\is_string($hash)) {
                $known[(string) $input] = $hash;
            }
        }

        return new self($known);
    }

    public function __toString(): string
    {
        return json_encode($this->hashes, \JSON_THROW_ON_ERROR);
    }

    /** @return list<string> inputs both know that differ */
    public function changedIn(self $other): array
    {
        return array_keys(array_diff_assoc(array_intersect_key($this->hashes, $other->hashes), $other->hashes));
    }

    public function has(string $input, mixed $value): bool
    {
        return ($this->hashes[$input] ?? null) === self::hash(FormValues::plain($value));
    }

    private static function hash(mixed $value): string
    {
        return substr(hash('sha256', json_encode($value === [] ? null : $value, \JSON_THROW_ON_ERROR | \JSON_INVALID_UTF8_SUBSTITUTE)), 0, 12);
    }
}
