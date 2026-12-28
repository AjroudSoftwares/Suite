<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Form;

use AjroudSoftwares\AdminBundle\Block\Blocks;
use AjroudSoftwares\AdminBundle\Block\BlockType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\CallbackTransformer;
use Symfony\Component\Form\Exception\TransformationFailedException;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Content blocks, edited one by one by admin.js; the submitted value is their JSON.
 *
 * @internal
 */
final class BlocksType extends AbstractType
{
    public function __construct(private readonly Blocks $blocks)
    {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $types = self::types($options['blocks']);
        $builder->addModelTransformer(new CallbackTransformer(
            static fn (mixed $value): mixed => $value,
            function (mixed $value) use ($types): ?string {
                try {
                    return $this->blocks->clean(\is_string($value) ? $value : '', $types);
                } catch (\InvalidArgumentException $e) {
                    throw new TransformationFailedException($e->getMessage(), 0, $e, $e->getMessage());
                }
            },
        ));
    }

    public function buildView(FormView $view, FormInterface $form, array $options): void
    {
        $view->vars['blocks'] = self::types($options['blocks']);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['blocks' => BlockType::builtIn()])->setAllowedTypes('blocks', BlockType::class . '[]');
    }

    public function getParent(): string
    {
        return TextareaType::class;
    }

    public function getBlockPrefix(): string
    {
        return 'admin_blocks';
    }

    /** @return list<BlockType> */
    private static function types(mixed $types): array
    {
        return array_values(array_filter(\is_array($types) ? $types : [], static fn (mixed $type): bool => $type instanceof BlockType));
    }
}
