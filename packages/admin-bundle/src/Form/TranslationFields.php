<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Form;

use AjroudSoftwares\AdminBundle\Config\AdminSettings;
use AjroudSoftwares\AdminBundle\Field\Field;
use AjroudSoftwares\AdminBundle\Field\Page;
use AjroudSoftwares\AdminBundle\Resource\AdminResource;
use AjroudSoftwares\AdminBundle\Translation\TranslatableAdapter;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormInterface;

/**
 * Language tabs of a translatable field: the mapped input holds the default locale (the entity's own column), one
 * unmapped input "<field>__<locale>" per other content locale holds a translation, saved through the adapter.
 *
 * @internal
 */
final readonly class TranslationFields
{
    public const string SEPARATOR = '__';

    public function __construct(
        private TranslatableAdapter $adapter,
        private AdminSettings $settings,
    ) {
    }

    public function defaultLocale(): string
    {
        return $this->adapter->defaultLocale();
    }

    /** @return list<string> content locales other than the default one */
    public function otherLocales(): array
    {
        return array_values(array_filter($this->settings->contentLocales, fn (string $l): bool => $l !== $this->defaultLocale()));
    }

    /** Makes lists and forms show the entity's own columns (default locale), never the request locale's translation. */
    public function prepare(): void
    {
        $this->adapter->useDefaultLocale();
    }

    /**
     * @param FormBuilderInterface<object|null> $builder
     * @param class-string<\Symfony\Component\Form\FormTypeInterface> $type
     * @param array<string, mixed> $options options of the default-locale input
     */
    public function add(FormBuilderInterface $builder, Field $field, string $type, array $options, object $entity): void
    {
        $translations = $this->adapter->load($entity);
        foreach ($this->otherLocales() as $locale) {
            $builder->add($field->name . self::SEPARATOR . $locale, $type, [
                'mapped' => false,
                'required' => false,
                'data' => $translations[$locale][$field->name] ?? null,
                'attr' => $this->attributes($locale, $options),
                'label' => $options['label'] ?? null,
                'help' => null,
            ] + array_diff_key($options, array_flip(['required', 'attr', 'label', 'help', 'constraints', 'data'])));
        }
    }

    /**
     * Attributes of an input written in a locale: lang, and dir for right-to-left languages.
     *
     * @param array<string, mixed> $options
     *
     * @return array<string, mixed>
     */
    public function attributes(string $locale, array $options): array
    {
        $attr = \is_array($options['attr'] ?? null) ? array_filter($options['attr'], \is_string(...), \ARRAY_FILTER_USE_KEY) : [];

        return ['lang' => $locale, 'dir' => $this->settings->isRtl($locale) ? 'rtl' : 'ltr'] + $attr;
    }

    /** Stores the translation inputs of a submitted, valid form (after the entity itself was flushed). */
    public function save(AdminResource $resource, object $entity, FormInterface $form): bool
    {
        $saved = false;
        foreach ($resource->fieldsOn(Page::Form) as $field) {
            if (!$field->isTranslatable()) {
                continue;
            }
            foreach ($this->otherLocales() as $locale) {
                $name = $field->name . self::SEPARATOR . $locale;
                if ($form->has($name)) {
                    $value = $form->get($name)->getData();
                    $this->adapter->save($entity, $field->name, $locale, \is_scalar($value) ? (string) $value : null);
                    $saved = true;
                }
            }
        }

        return $saved;
    }

    /**
     * Translations of a record, for the detail page: locale => field => value.
     *
     * @return array<string, array<string, ?string>>
     */
    public function load(object $entity): array
    {
        return $this->adapter->load($entity);
    }
}
