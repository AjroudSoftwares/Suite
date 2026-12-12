<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Form;

use Doctrine\Common\Collections\Collection;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\CallbackTransformer;
use Symfony\Component\Form\Exception\TransformationFailedException;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * A relation edited with a search box (widget: admin_autocomplete_widget). The browser posts identifiers; the
 * "loader" option turns each back into a record, within the target admin's scope, so a forged id cannot reach a
 * record the user may not see. Built by CrudFormFactory for fields with ->autocomplete().
 *
 * @internal
 */
final class AutocompleteType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        /** @var \Closure(object): string $id */
        $id = $options['identify'];
        /** @var \Closure(string): ?object $load */
        $load = $options['loader'];
        $multiple = (bool) $options['multiple'];
        $builder->addModelTransformer(new CallbackTransformer(
            static function (mixed $value) use ($id, $multiple): array|string {
                $records = $value instanceof Collection ? $value->toArray() : (\is_array($value) ? $value : ($value === null ? [] : [$value]));
                $ids = array_values(array_map($id, array_filter($records, \is_object(...))));

                return $multiple ? $ids : ($ids[0] ?? '');
            },
            static function (mixed $value) use ($load, $multiple): array|object|null {
                $ids = array_values(array_filter(\is_array($value) ? $value : [$value], static fn (mixed $v): bool => \is_string($v) && $v !== ''));
                $records = [];
                foreach ($ids as $identifier) {
                    $records[] = $load($identifier) ?? throw new TransformationFailedException(\sprintf('Unknown record "%s".', $identifier), invalidMessage: 'This value is not valid.');
                }

                return $multiple ? $records : ($records[0] ?? null);
            },
        ));
    }

    public function buildView(FormView $view, FormInterface $form, array $options): void
    {
        /** @var \Closure(object): string $id */
        $id = $options['identify'];
        /** @var \Closure(object): string $label */
        $label = $options['label_of'];
        $data = $form->getData();
        $records = $data instanceof Collection ? $data->toArray() : (\is_array($data) ? $data : ($data === null ? [] : [$data]));
        $view->vars['selected'] = array_values(array_map(static fn (object $r): array => ['id' => $id($r), 'label' => $label($r)], array_filter($records, \is_object(...))));
        $view->vars['url'] = $options['url'];
        $view->vars['multiple'] = $options['multiple'];
        $name = $view->vars['full_name'];
        if ($options['multiple'] && \is_string($name)) {
            $view->vars['full_name'] = $name . '[]'; // a multiple select posts a list
        }
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setRequired(['url', 'loader', 'identify', 'label_of']);
        $resolver->setDefaults(['multiple' => false, 'compound' => false, 'invalid_message' => 'This value is not valid.']);
        $resolver->setAllowedTypes('url', 'string');
        $resolver->setAllowedTypes('loader', \Closure::class);
        $resolver->setAllowedTypes('identify', \Closure::class);
        $resolver->setAllowedTypes('label_of', \Closure::class);
        $resolver->setAllowedTypes('multiple', 'bool');
    }

    public function getBlockPrefix(): string
    {
        return 'admin_autocomplete';
    }
}
