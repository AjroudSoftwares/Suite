<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Source;

use AjroudSoftwares\AdminBundle\Field\Field;
use AjroudSoftwares\AdminBundle\Field\FieldType;
use AjroudSoftwares\AdminBundle\Form\TranslationFields;
use AjroudSoftwares\AdminBundle\Resource\AdminResource;
use AjroudSoftwares\AdminBundle\Source\Entity\Source;
use AjroudSoftwares\AdminBundle\Twig\LabelTranslator;
use Symfony\Component\PropertyAccess\PropertyAccessorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * What is missing in the sources of a record: asked before it is published, and shown on its page.
 *
 * @internal
 */
final readonly class SourceCheck
{
    public function __construct(
        private Sources $sources,
        private TranslationFields $translations,
        private PropertyAccessorInterface $properties,
        private LabelTranslator $labels,
        private TranslatorInterface $translator,
    ) {
    }

    /**
     * @param string|null $locale null for every language
     *
     * @return list<string> messages; none when nothing is missing or the admin has no sources
     */
    public function problems(AdminResource $resource, object $record, ?string $locale = null): array
    {
        $rules = $resource->config->getSources();
        if ($rules === null) {
            return [];
        }
        $numbers = array_map(static fn (Source $source): int => $source->number, $this->sources->of($record));
        $problems = $rules->required && $numbers === [] ? [$this->translator->trans('sources.problem.none', [], 'AjroudAdmin')] : [];
        $texts = $this->texts($resource, $record);
        foreach ($texts as $input => $text) {
            if ($locale !== null && !$this->isShownIn($resource, $texts, $input, $locale)) {
                continue;
            }
            $label = $this->labels->input($resource, $input);
            foreach (array_diff(Citations::numbers($text), $numbers) as $number) {
                $problems[] = $this->translator->trans('sources.problem.unknown', ['%field%' => $label, '%number%' => $number], 'AjroudAdmin');
            }
            if (Citations::hasMissing($text)) {
                $problems[] = $this->translator->trans('sources.problem.missing', ['%field%' => $label], 'AjroudAdmin');
            }
        }

        return $problems;
    }

    /** @return list<string> labels of the texts that cite this source */
    public function citing(AdminResource $resource, object $record, int $number): array
    {
        $texts = array_filter($this->texts($resource, $record), static fn (string $text): bool => \in_array($number, Citations::numbers($text), true));

        return array_map(fn (string $input): string => $this->labels->input($resource, $input), array_keys($texts));
    }

    /**
     * A page in another language shows the main text where its own is missing.
     *
     * @param array<string, string> $texts
     */
    private function isShownIn(AdminResource $resource, array $texts, string $input, string $locale): bool
    {
        [$name, $language] = explode(TranslationFields::SEPARATOR, $input, 2) + [1 => $this->translations->defaultLocale()];

        return $language === $locale
            || ($language === $this->translations->defaultLocale() && ($resource->field($name)?->isTranslatable() !== true || ($texts[$name . TranslationFields::SEPARATOR . $locale] ?? '') === ''));
    }

    /** @return array<string, string> long texts by input: "body", "body__ar" */
    private function texts(AdminResource $resource, object $record): array
    {
        $fields = array_filter($resource->fields, static fn (Field $field): bool => \in_array($field->type, [FieldType::RichText, FieldType::Textarea, FieldType::Blocks], true));
        $texts = [];
        $translations = $this->translations->load($record);
        foreach ($fields as $field) {
            $texts[$field->name] = $this->properties->isReadable($record, $field->getPath()) ? $this->properties->getValue($record, $field->getPath()) : null;
            foreach ($field->isTranslatable() ? $translations : [] as $locale => $values) {
                $texts[$field->name . TranslationFields::SEPARATOR . $locale] = $values[$field->name] ?? null;
            }
        }

        return array_filter($texts, \is_string(...));
    }
}
