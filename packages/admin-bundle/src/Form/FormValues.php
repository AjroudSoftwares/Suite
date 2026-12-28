<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Form;

use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\FormInterface;

/**
 * The values of a form as a browser would send them, which can be stored, compared and put back in the form.
 *
 * @internal
 */
final class FormValues
{
    /** @param FormInterface<mixed> $form */
    public static function of(FormInterface $form): mixed
    {
        return $form->getConfig()->getCompound() && \count($form) > 0
            ? array_map(self::of(...), $form->all())
            : self::plain($form->getViewData());
    }

    /** As JSON gives it back, and as a browser would send it. */
    public static function plain(mixed $value): mixed
    {
        return match (true) {
            \is_array($value) => array_map(self::plain(...), $value),
            $value === true => '1',
            $value instanceof \Stringable, \is_int($value), \is_float($value) => (string) $value,
            \is_string($value) && $value !== '' => str_replace("\r\n", "\n", $value),
            default => null,
        };
    }

    /**
     * Shows other values in the inputs; the record itself is not touched before the person submits.
     *
     * @param FormInterface<mixed> $form
     * @param array<string, mixed> $values by input
     */
    public static function fill(FormInterface $form, array $values): void
    {
        foreach ($values as $input => $value) {
            if ($form->has($input) && (\is_string($value) || \is_array($value) || $value === null)) {
                $form->get($input)->submit($value);
            }
        }
    }

    /** @param FormInterface<mixed> $form */
    public static function isSecret(FormInterface $form): bool
    {
        return self::isA($form, PasswordType::class);
    }

    /** @param FormInterface<mixed> $form */
    public static function isFile(FormInterface $form): bool
    {
        return self::isA($form, FileType::class);
    }

    /**
     * @param FormInterface<mixed> $form
     * @param class-string         $class
     */
    private static function isA(FormInterface $form, string $class): bool
    {
        for ($type = $form->getConfig()->getType(); $type !== null; $type = $type->getParent()) {
            if ($type->getInnerType() instanceof $class) {
                return true;
            }
        }

        return array_any($form->all(), static fn (FormInterface $child): bool => self::isA($child, $class));
    }
}
