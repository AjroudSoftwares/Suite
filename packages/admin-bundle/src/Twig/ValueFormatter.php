<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Twig;

use AjroudSoftwares\AdminBundle\Field\Field;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Formats values for display in the current admin locale (dates, numbers, records).
 *
 * @internal
 */
final readonly class ValueFormatter
{
    public function __construct(
        private RequestStack $requests,
        private LabelTranslator $labels,
    ) {
    }

    /**
     * Label of a choice value: the configured label; for an enum, its translation (TranslatableInterface), its
     * label() method, or the humanized case.
     */
    public function choice(Field $field, mixed $value): string
    {
        if (is_iterable($value)) { // a multiple choice (a JSON or simple_array column)
            return implode(', ', array_map(fn (mixed $item): string => $this->choice($field, $item), [...$value]));
        }
        if ($value instanceof \UnitEnum) {
            return $this->labels->enum($value);
        }
        $choices = $field->getChoices();
        $key = \is_scalar($value) ? (string) $value : '';

        return \is_array($choices) && isset($choices[$key]) ? $this->labels->text($choices[$key]) : $key;
    }

    public function date(?\DateTimeInterface $value, bool $withTime = false): string
    {
        if ($value === null) {
            return '';
        }
        $formatter = new \IntlDateFormatter($this->locale(), \IntlDateFormatter::MEDIUM, $withTime ? \IntlDateFormatter::SHORT : \IntlDateFormatter::NONE, $value->getTimezone());

        return (string) $formatter->format($value);
    }

    public function number(int|float|string|null $value, bool $decimal = true): string
    {
        if ($value === null || $value === '') {
            return '';
        }
        $formatter = new \NumberFormatter($this->locale(), \NumberFormatter::DECIMAL);
        if (!$decimal) {
            $formatter->setAttribute(\NumberFormatter::MAX_FRACTION_DIGITS, 0);
        }

        return (string) $formatter->format((float) $value);
    }

    /** An amount with its currency ("1 500,00 €"), or a plain number when the currency is unknown. */
    public function money(int|float|string|null $value, ?string $currency): string
    {
        if ($value === null || $value === '') {
            return '';
        }
        if ($currency === null || !preg_match('/^[A-Z]{3}$/', $currency)) {
            return $this->number($value);
        }

        return (string) (new \NumberFormatter($this->locale(), \NumberFormatter::CURRENCY))->formatCurrency((float) $value, $currency);
    }

    /** A fraction as a percentage (0.19 → "19 %"). */
    public function percent(int|float|string|null $value): string
    {
        if ($value === null || $value === '') {
            return '';
        }
        $formatter = new \NumberFormatter($this->locale(), \NumberFormatter::PERCENT);
        $formatter->setAttribute(\NumberFormatter::MAX_FRACTION_DIGITS, 2);

        return (string) $formatter->format((float) $value);
    }

    /** A record as text: its __toString() when it has one, otherwise its class and identifier. */
    public function record(?object $record): string
    {
        if ($record === null) {
            return '';
        }
        if ($record instanceof \Stringable) {
            return (string) $record;
        }
        $id = method_exists($record, 'getId') ? $record->getId() : null;

        return (new \ReflectionClass($record))->getShortName() . (\is_scalar($id) ? ' #' . $id : '');
    }

    private function locale(): string
    {
        return $this->requests->getCurrentRequest()?->getLocale() ?? \Locale::getDefault();
    }
}
