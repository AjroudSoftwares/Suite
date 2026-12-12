<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\CallbackTransformer;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;

/**
 * A list of strings (a JSON or simple_array column) edited as a textarea, one item per line. Empty lines and
 * surrounding spaces are dropped. Usable in your own forms too.
 */
final class ListType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->addModelTransformer(new CallbackTransformer(
            static fn (mixed $list): string => \is_array($list) ? implode("\n", array_filter($list, \is_scalar(...))) : '',
            static fn (mixed $text): array => \is_string($text)
                ? array_values(array_filter(array_map(trim(...), preg_split('/\R/', $text) ?: []), static fn (string $item): bool => $item !== ''))
                : [],
        ));
    }

    public function getParent(): string
    {
        return TextareaType::class;
    }

    public function getBlockPrefix(): string
    {
        return 'admin_list';
    }
}
