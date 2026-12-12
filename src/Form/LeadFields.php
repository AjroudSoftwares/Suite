<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\LeadBudget;
use App\Entity\LeadTimeline;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\FormBuilderInterface;

/** Optional lead details shared by the contact and meeting forms; `attribution` is filled by app.js. */
trait LeadFields
{
    /** @param FormBuilderInterface<mixed> $builder */
    private function addLeadFields(FormBuilderInterface $builder): void
    {
        $builder
            ->add('budget', EnumType::class, ['class' => LeadBudget::class, 'required' => false, 'placeholder' => 'contact.choose'])
            ->add('timeline', EnumType::class, ['class' => LeadTimeline::class, 'required' => false, 'placeholder' => 'contact.choose'])
            ->add('attribution', HiddenType::class, ['mapped' => false, 'required' => false]);
    }
}
