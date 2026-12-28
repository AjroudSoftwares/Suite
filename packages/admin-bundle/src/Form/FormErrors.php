<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Form;

use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormErrorIterator;
use Symfony\Component\Form\FormInterface;

/**
 * Every error of a form and its fields. A flattened list holds no other list, but Symfony 8.1 declares that it may
 * and 8.2 that it does not: this is the one place that has to please both.
 *
 * @internal
 */
final class FormErrors
{
    /**
     * @param FormInterface<mixed> $form
     *
     * @return list<FormError>
     */
    public static function of(FormInterface $form): array
    {
        $errors = [];
        foreach ($form->getErrors(true) as $error) {
            $errors[] = self::one($error);
        }

        return array_values(array_filter($errors));
    }

    /** @param FormError|FormErrorIterator<FormError> $error */
    private static function one(FormError|FormErrorIterator $error): ?FormError
    {
        return $error instanceof FormError ? $error : null;
    }
}
