<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Source;

use AjroudSoftwares\AdminBundle\Source\Entity\Source;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\Extension\Core\Type\UrlType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * The form of a source.
 *
 * @internal
 */
final class SourceType extends AbstractType
{
    public const array FIELDS = ['title', 'author', 'publisher', 'date', 'locator', 'url'];

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        foreach (self::FIELDS as $name) {
            $builder->add($name, $name === 'url' ? UrlType::class : TextType::class, [
                'label' => 'sources.field.' . $name,
                'required' => $name === 'title',
                'help' => \in_array($name, ['date', 'locator'], true) ? 'sources.help.' . $name : null,
            ] + ($name === 'url' ? ['default_protocol' => null] : []));
        }
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => Source::class, 'translation_domain' => 'AjroudAdmin']);
    }
}
