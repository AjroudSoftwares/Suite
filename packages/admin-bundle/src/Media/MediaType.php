<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Media;

use AjroudSoftwares\AdminBundle\Config\AdminSettings;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Length;

/**
 * Alternative texts, credit and licence of an image.
 *
 * @internal
 */
final class MediaType extends AbstractType
{
    public function __construct(private readonly AdminSettings $settings)
    {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $alts = $builder->create('alts', FormType::class, ['label' => 'media.alt', 'help' => 'media.alt_help']);
        foreach ($this->settings->contentLocales as $locale) {
            $alts->add($locale, TextType::class, [
                'label' => ucfirst(\Locale::getDisplayName($locale, \Locale::getDefault()) ?: $locale), 'translation_domain' => false, 'required' => false,
                'attr' => ['lang' => $locale, 'dir' => $this->settings->isRtl($locale) ? 'rtl' : 'ltr'],
                'constraints' => [new Length(max: 500)],
            ]);
        }
        $builder->add($alts)
            ->add('credit', TextType::class, ['label' => 'media.credit', 'required' => false, 'constraints' => [new Length(max: 255)]])
            ->add('licence', TextType::class, ['label' => 'media.licence', 'help' => 'media.licence_help', 'required' => false, 'constraints' => [new Length(max: 255)]]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['translation_domain' => 'AjroudAdmin']);
    }
}
