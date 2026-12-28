<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Publishing;

use AjroudSoftwares\AdminBundle\Config\AdminSettings;
use AjroudSoftwares\AdminBundle\Field\Field;
use AjroudSoftwares\AdminBundle\Block\Blocks;
use AjroudSoftwares\AdminBundle\Field\FieldType;
use AjroudSoftwares\AdminBundle\Form\TranslationFields;
use AjroudSoftwares\AdminBundle\Resource\AdminResource;
use AjroudSoftwares\AdminBundle\Twig\LabelTranslator;
use AjroudSoftwares\AdminBundle\Twig\ValueFormatter;
use AjroudSoftwares\AdminBundle\Upload\FileStorage;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Two versions of a record, side by side for a person: the fields that differ, as text.
 *
 * @internal
 */
final readonly class Comparison
{
    public function __construct(
        private LabelTranslator $labels,
        private ValueFormatter $formatter,
        private TranslationFields $translations,
        private AdminSettings $settings,
        private FileStorage $storage,
        private ManagerRegistry $doctrine,
        private TranslatorInterface $translator,
    ) {
    }

    /**
     * @param array<string, mixed> $before
     * @param array<string, mixed> $after
     *
     * @return list<array{label: string, locale: ?string, rtl: bool, images: ?array{?string, ?string}, parts: list<array{string, string}>}>
     */
    public function rows(AdminResource $resource, array $before, array $after): array
    {
        $rows = [];
        $order = array_flip(array_map(static fn (Field $field): string => $field->name, $resource->fields));
        $inputs = Snapshots::difference($before, $after);
        $position = static fn (string $input): int => $order[explode(TranslationFields::SEPARATOR, $input)[0]] ?? \PHP_INT_MAX;
        usort($inputs, static fn (string $a, string $b): int => $position($a) <=> $position($b));
        foreach ($inputs as $input) {
            if ($input === Snapshots::STATES) {
                $rows[] = $this->row($this->translator->trans('publishing.card.title', [], 'AjroudAdmin'), null, $this->states($resource, $before[$input]), $this->states($resource, $after[$input]));
                continue;
            }
            $parts = explode(TranslationFields::SEPARATOR, $input, 2);
            $field = $resource->field($parts[0]);
            if ($field === null) {
                continue;
            }
            $locale = $field->isTranslatable() ? $parts[1] ?? $this->translations->defaultLocale() : null;
            $label = $this->labels->field($resource, $field);
            if ($field->type === FieldType::Image) {
                $rows[] = ['images' => [$this->url($before[$input]), $this->url($after[$input])], 'parts' => []] + $this->row($label, null, '', '');
                continue;
            }
            $old = $this->text($field, $before[$input]);
            $new = $this->text($field, $after[$input]);
            // Only the formatting of a rich text changed: show its HTML.
            $rows[] = $old === $new ? $this->row($label, $locale, self::raw($before[$input]), self::raw($after[$input])) : $this->row($label, $locale, $old, $new);
        }

        return $rows;
    }

    /** @return array{label: string, locale: ?string, rtl: bool, images: null, parts: list<array{string, string}>} */
    private function row(string $label, ?string $locale, string $before, string $after): array
    {
        return ['label' => $label, 'locale' => $locale, 'rtl' => $locale !== null && $this->settings->isRtl($locale), 'images' => null, 'parts' => TextDiff::compare($before, $after)];
    }

    private function text(Field $field, mixed $value): string
    {
        return match ($field->type) {
            FieldType::RichText => self::plainText(self::raw($value)),
            FieldType::Blocks => Blocks::plainText(self::raw($value)),
            FieldType::Boolean => $this->translator->trans($value !== null ? 'crud.yes' : 'crud.no', [], 'AjroudAdmin'),
            FieldType::Choice => $this->choices($field, $value),
            FieldType::Relation => implode(', ', array_map(fn (string $id): string => $this->related($field, $id), self::strings($value))),
            FieldType::Date, FieldType::DateTime => str_replace('T', ' ', self::raw($value)),
            default => self::raw($value),
        };
    }

    private function choices(Field $field, mixed $value): string
    {
        $choices = $field->getChoices();
        $labels = [];
        foreach (self::strings($value) as $choice) {
            $case = \is_string($choices) ? $choices::tryFrom($choice) : null;
            $labels[] = $this->formatter->choice($field, $case ?? $choice);
        }

        return implode(', ', $labels);
    }

    private function related(Field $field, string $id): string
    {
        $class = $field->getTargetEntity();
        $record = $class !== null && class_exists($class) ? $this->doctrine->getManagerForClass($class)?->find($class, $id) : null;

        return $record !== null ? $this->formatter->record($record) : '#' . $id;
    }

    private function states(AdminResource $resource, mixed $states): string
    {
        $field = $resource->field($resource->config->getPublishing()->field ?? '');
        $states = \is_array($states) ? $states : [];
        $texts = [];
        foreach ($states as $locale => $place) {
            $label = $field !== null ? $this->formatter->choice($field, $place) : self::raw($place);
            $texts[] = \count($states) > 1 ? strtoupper((string) $locale) . ': ' . $label : $label;
        }

        return implode(', ', $texts);
    }

    private function url(mixed $file): ?string
    {
        return \is_string($file) ? $this->storage->url($file) : null;
    }

    private static function raw(mixed $value): string
    {
        return implode("\n", self::strings($value));
    }

    /** @return list<string> */
    private static function strings(mixed $value): array
    {
        if (\is_array($value)) {
            return array_merge(...array_values(array_map(self::strings(...), $value)) ?: [[]]);
        }

        return \is_scalar($value) ? [(string) $value] : [];
    }

    private static function plainText(string $html): string
    {
        $text = (string) preg_replace(['/<br\s*\/?>/i', '/<\/(p|h\d|li|blockquote|tr|div|pre)>/i', '/<li\b[^>]*>/i'], ["\n", "\n", '• '], $html);

        return trim(html_entity_decode(strip_tags($text), \ENT_QUOTES | \ENT_HTML5, 'UTF-8'));
    }
}
