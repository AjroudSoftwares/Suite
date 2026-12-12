<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\Contact;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/** @extends AbstractType<Contact> */
class ContactType extends AbstractType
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
        ;
        $this->addLeadFields($builder);
        $builder->get('message')->addModelTransformer(new PlainTextToHtmlTransformer());
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Contact::class,
            // Stateless token (checks Origin/Referer): the page needs no session, so it can be cached.
            'csrf_token_id' => 'public_form',
        ]);
    }
}
