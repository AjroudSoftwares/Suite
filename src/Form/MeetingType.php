<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\Meeting;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CollectionType;
use Symfony\Component\Form\Extension\Core\Type\DateTimeType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/** @extends AbstractType<Meeting> */
class MeetingType extends AbstractType
{
    use LeadFields;

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('name', null, [
                'required' => true,
            ])
            ->add('email', EmailType::class, [
                'required' => true,
            ])
            ->add('subject', null, [
                'required' => true,
            ])
            ->add('message', TextareaType::class, ['attr' => ['rows' => 6]])
            ->add('dates', CollectionType::class, [
                'label' => false,
                'entry_type' => DateTimeType::class,
                'entry_options' => [
                    'widget' => 'single_text',
                    'input' => 'datetime_immutable',
                ],
                'allow_add' => true,
                'allow_delete' => true,
            ])
        ;
        $this->addLeadFields($builder);
        $builder->get('message')->addModelTransformer(new PlainTextToHtmlTransformer());
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Meeting::class,
            // Stateless token (checks Origin/Referer): the page needs no session, so it can be cached.
            'csrf_token_id' => 'public_form',
        ]);
    }
}
