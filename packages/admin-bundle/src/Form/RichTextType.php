<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * A textarea turned into a Tiptap editor by admin.js (widget: admin_richtext_widget in form/theme.html.twig).
 * The submitted HTML is cleaned with the "ajroud_admin.rich_text" sanitizer (see AjroudAdminBundle::prependExtension()).
 * Usable in your own forms too.
 */
final class RichTextType extends AbstractType
{
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'sanitize_html' => true,
            'sanitizer' => 'ajroud_admin.rich_text',
        ]);
    }

    public function getParent(): string
    {
        return TextareaType::class;
    }

    public function getBlockPrefix(): string
    {
        return 'admin_richtext';
    }
}
