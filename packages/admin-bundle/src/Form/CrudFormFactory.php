<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Form;

use AjroudSoftwares\AdminBundle\Field\Field;
use AjroudSoftwares\AdminBundle\Field\FieldType;
use AjroudSoftwares\AdminBundle\Field\Page;
use AjroudSoftwares\AdminBundle\Publishing\RecordChanges;
use AjroudSoftwares\AdminBundle\Resource\AdminResource;
use AjroudSoftwares\AdminBundle\Twig\LabelTranslator;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;

/**
 * Builds the create/edit form of an admin from its form fields. Each field type maps to one Symfony form type
 * (FieldType::formType()); Field::form() overrides the type and options.
 *
 * @internal
 */
final readonly class CrudFormFactory
{
    public function __construct(
        private FormFactoryInterface $forms,
        private LabelTranslator $labels,
        private TranslationFields $translations,
        private UploadFields $uploads,
        private AutocompleteOptions $autocomplete,
        private ?RecordChanges $changes = null,
    ) {
    }

    /**
     * The create ($creating) or edit form; with $only, the edit form of that one field (inline editing on the list:
     * a translatable field then edits its default-locale value only).
     *
     * @return FormInterface<object>
     */
    public function create(AdminResource $resource, object $entity, bool $creating = false, ?string $only = null, bool $csrf = true): FormInterface
    {
        $builder = $this->forms->createNamedBuilder('entity', FormType::class, $entity, [
            'data_class' => $resource->metadata->entity,
            'translation_domain' => false, // labels arrive translated
            'csrf_protection' => $csrf,
        ]);
        foreach ($resource->fieldsOn(Page::Form) as $field) {
            $type = $field->getFormType();
            if ($type === null || !$field->isOnForm($creating) || ($only !== null && $field->name !== $only)) {
                continue;
            }
            $type = $field->type === FieldType::Choice && \is_string($field->getChoices()) ? EnumType::class : $type;
            $options = $this->options($resource, $field);
            if ($field->type === FieldType::Relation && $field->isAutocomplete()) {
                $type = AutocompleteType::class;
                $options = ['by_reference' => !$field->isMultiple()] + $this->autocomplete->for($field) + array_intersect_key($options, array_flip(['label', 'required', 'help']));
            }
            if ($field->type === FieldType::Image) {
                $this->uploads->add($builder, $field, $options, $entity);
            } elseif ($field->isTranslatable() && $only === null) {
                // The default-locale input is the entity's own column; the other locales are extra inputs.
                $options['attr'] = $this->translations->attributes($this->translations->defaultLocale(), $options);
                $builder->add($field->name, $type, $options);
                $this->translations->add($builder, $field, $type, $options, $entity);
            } else {
                $builder->add($field->name, $type, $options);
            }
        }

        $form = $builder->getForm();
        $this->changes?->start($resource, $entity, $form, $creating, $only !== null);

        return $form;
    }

    /** @return array<string, mixed> */
    private function options(AdminResource $resource, Field $field): array
    {
        $options = [
            'label' => $this->labels->field($resource, $field),
            'required' => $field->isRequired(),
        ];
        if ($field->getHelp() !== null) {
            $options['help'] = $this->labels->text($field->getHelp());
        }
        if ($field->hasPath()) {
            $options['property_path'] = $field->getPath();
        }
        $options += match ($field->type) {
            FieldType::Textarea => ['attr' => ['rows' => 6]],
            FieldType::List => ['attr' => ['rows' => 4]],
            FieldType::Money => ['scale' => 2, 'html5' => true, 'attr' => ['step' => '0.01']],
            FieldType::Percent => ['scale' => 2, 'html5' => true],
            FieldType::Boolean => ['required' => false, 'label_attr' => ['class' => 'checkbox-switch']],
            FieldType::Choice => $this->choiceOptions($field),
            FieldType::Date, FieldType::DateTime => ['widget' => 'single_text', 'input' => match (true) {
                $field->hasPath() => 'string',
                $field->isImmutableDate() => 'datetime_immutable',
                default => 'datetime',
            }] + ($field->hasPath() && $field->type === FieldType::DateTime ? ['input_format' => 'Y-m-d H:i:s'] : []),
            FieldType::Relation => [
                'class' => $field->getTargetEntity(),
                'multiple' => $field->isMultiple(),
                'by_reference' => !$field->isMultiple(),
                'placeholder' => $field->isMultiple() ? null : '',
                'attr' => $field->isMultiple() ? ['size' => 6] : [],
            ],
            default => [],
        };

        return $field->getFormOptions() + $options;
    }

    /** @return array<string, mixed> */
    private function choiceOptions(Field $field): array
    {
        $choices = $field->getChoices();
        if (\is_string($choices)) {
            return [
                'class' => $choices,
                'choice_label' => $this->labels->enum(...),
                'placeholder' => $field->isRequired() ? null : '',
            ];
        }

        // Labels may be translation keys: the form shows them translated (the form's translation_domain is off).
        $labels = array_map($this->labels->text(...), $choices ?? []);

        return ['choices' => array_flip($labels), 'placeholder' => $field->isRequired() ? null : ''];
    }
}
