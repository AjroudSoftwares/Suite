<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Twig;

use AjroudSoftwares\AdminBundle\Field\Field;
use AjroudSoftwares\AdminBundle\Form\TranslationFields;
use AjroudSoftwares\AdminBundle\Resource\AdminResource;
use AjroudSoftwares\AdminBundle\Resource\ResourceMetadata;
use Symfony\Component\Translation\TranslatorBagInterface;
use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Labels of admins and fields, in domain "messages":
 * - an explicit label (plain text or a translation key) is translated;
 * - otherwise the key "admin.<admin name>.<field>" is used when the app defines it;
 * - otherwise the field name, humanized ("createdAt" → "Created at").
 *
 * @internal
 */
final readonly class LabelTranslator
{
    public function __construct(private TranslatorInterface $translator)
    {
    }

    public function field(AdminResource $resource, Field $field): string
    {
        if ($field->getLabel() !== null) {
            return $this->text($field->getLabel());
        }
        $key = \sprintf('admin.%s.%s', str_replace('-', '_', $resource->name()), $field->name);

        return $this->defined($key) ? $this->translator->trans($key) : self::humanize($field->name);
    }

    public function resource(ResourceMetadata $metadata, bool $singular = false): string
    {
        return $this->text($singular ? $metadata->singular : $metadata->label);
    }

    /** Translates a label that may be a key or plain text. */
    public function text(string $label): string
    {
        return $this->translator->trans($label);
    }

    /** Label of an enum case: its translation (TranslatableInterface), its label() method, or the humanized case. */
    public function enum(\UnitEnum $case): string
    {
        if ($case instanceof TranslatableInterface) {
            return $case->trans($this->translator, $this->translator->getLocale());
        }
        $label = method_exists($case, 'label') ? $case->label() : null;

        return \is_string($label) ? $label : self::humanize($case->name);
    }

    public static function humanize(string $name): string
    {
        $words = strtolower(trim((string) preg_replace(['/([a-z\d])([A-Z])/', '/[_.-]+/'], ['$1 $2', ' '], $name)));

        return ucfirst($words);
    }

    private function defined(string $key): bool
    {
        return $this->translator instanceof TranslatorBagInterface && $this->translator->getCatalogue()->has($key);
    }

    /** "Title (AR)" for the input "title__ar". */
    public function input(AdminResource $resource, string $input): string
    {
        $parts = explode(TranslationFields::SEPARATOR, $input, 2);
        $name = $parts[0];
        $locale = $parts[1] ?? null;
        $field = $resource->field($name);

        return ($field !== null ? $this->field($resource, $field) : $name) . ($locale !== null ? ' (' . strtoupper($locale) . ')' : '');
    }
}
