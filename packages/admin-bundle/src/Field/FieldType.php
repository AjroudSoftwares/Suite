<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Field;

use AjroudSoftwares\AdminBundle\Form\BlocksType;
use AjroudSoftwares\AdminBundle\Form\ListType;
use AjroudSoftwares\AdminBundle\Form\RichTextType;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\Extension\Core\Type;
use Symfony\Component\Form\FormTypeInterface;

/**
 * The kinds of field. Each one has a display template (templates/field/<value>.html.twig), a form type and a filter.
 * docs/reference/field-types.md is generated from this enum.
 */
enum FieldType: string
{
    case Id = 'id';
    case Text = 'text';
    case Textarea = 'textarea';
    case RichText = 'richtext';
    case Email = 'email';
    case Url = 'url';
    case Integer = 'integer';
    case Number = 'number';
    case Money = 'money';
    case Percent = 'percent';
    case Boolean = 'boolean';
    case Choice = 'choice';
    case Date = 'date';
    case DateTime = 'datetime';
    case Relation = 'relation';
    case List = 'list';
    case Image = 'image';
    case Children = 'children';
    case Blocks = 'blocks';

    public function description(): string
    {
        return match ($this) {
            self::Id => 'Identifier. Shown in the list and detail, never in forms.',
            self::Text => 'One line of text.',
            self::Textarea => 'Several lines of text; shortened in the list.',
            self::RichText => 'Formatted text (headings, bold, lists, links) edited with Tiptap; HTML cleaned on save and on display.',
            self::Email => 'An e-mail address, shown as a mailto link.',
            self::Url => 'A web address, shown as a link opening in a new tab.',
            self::Integer => 'A whole number, formatted for the locale.',
            self::Number => 'A decimal number, formatted for the locale.',
            self::Money => 'An amount in a currency: a fixed code (currency: \'EUR\') or another property of the record (currencyField: \'currency\').',
            self::Percent => 'A fraction shown and edited as a percentage (0.19 is 19 %).',
            self::Boolean => 'Yes/no, shown as a badge and edited with a switch.',
            self::Choice => 'One value among a fixed list (an array of value => label, or a backed enum; an enum implementing TranslatableInterface is shown translated).',
            self::Date => 'A date, formatted for the locale; edited with the browser date picker.',
            self::DateTime => 'A date and time, formatted for the locale; edited with the browser picker.',
            self::Relation => 'A link to other entities (many-to-one, or many-to-many with multiple()); shown with links to their admin.',
            self::List => 'A list of strings (JSON or simple_array column), edited one item per line, shown as badges.',
            self::Children => 'The records pointing to this one (inverse one-to-many), listed on the detail page with edit, delete and add buttons that open the child admin in a dialog.',
            self::Blocks => 'Content blocks in an order the editor chooses: text, quote, callout, reference, and your own types. A text column holds their JSON.',
            self::Image => 'An image file: the column keeps what FileStorage returns (a path by default); uploaded, replaced or removed in forms, shown as a thumbnail.',
        };
    }

    /** @return class-string<FormTypeInterface>|null null when the field is never editable */
    public function formType(): ?string
    {
        return match ($this) {
            self::Id => null,
            self::Text => Type\TextType::class,
            self::Textarea => Type\TextareaType::class,
            self::RichText => RichTextType::class,
            self::Email => Type\EmailType::class,
            self::Url => Type\UrlType::class,
            self::Integer => Type\IntegerType::class,
            self::Number, self::Money => Type\NumberType::class,
            self::Percent => Type\PercentType::class,
            self::Boolean => Type\CheckboxType::class,
            self::Choice => Type\ChoiceType::class,
            self::Date => Type\DateType::class,
            self::DateTime => Type\DateTimeType::class,
            self::Relation => EntityType::class,
            self::List => ListType::class,
            self::Image => Type\FileType::class,
            self::Blocks => BlocksType::class,
            self::Children => null,
        };
    }

    /** How filterable() fields of this type filter the list. */
    public function filterDescription(): string
    {
        return match ($this) {
            self::Text, self::Textarea, self::RichText, self::Email, self::Url => 'contains the text (case-insensitive)',
            self::Id, self::Integer, self::Number, self::Money, self::Percent => 'equals the number',
            self::Boolean => 'yes / no',
            self::Choice => 'equals the chosen value',
            self::Date, self::DateTime => 'between two dates (both optional)',
            self::Relation => 'is (or, for multiple(), includes) the chosen record',
            self::List, self::Blocks => 'contains the text (case-insensitive)',
            self::Image => 'has an image / has none',
            self::Children => 'not filterable',
        };
    }

    /** Whether the global search box looks into fields of this type by default. */
    public function searchableByDefault(): bool
    {
        return \in_array($this, [self::Text, self::Textarea, self::RichText, self::Email, self::Url], true);
    }

    public function sortableByDefault(): bool
    {
        return !\in_array($this, [self::Textarea, self::RichText, self::Relation, self::List, self::Image, self::Children, self::Blocks], true);
    }
}
