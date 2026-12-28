<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Field;

use Symfony\Component\Form\FormTypeInterface;

/**
 * One field of an admin, declared in Admin::fields(). The fluent methods configure it; once fields() has run the field
 * is locked and only the getters remain usable. docs/reference/field-options.md is generated from the methods below.
 */
final class Field
{
    private ?string $label = null;
    private ?string $help = null;
    /** @var array<string, bool> */
    private array $pages;
    private bool $sortable;
    private bool $searchable;
    private bool $filterable = false;
    private bool $required = false;
    private bool $multiple = false;
    private bool $translatable = false;
    private ?string $folder = null;
    private bool $autocomplete = false;
    private ?string $currency = null;
    private ?string $currencyField = null;
    /** @var array<string, string>|class-string<\BackedEnum>|null */
    private array|string|null $choices = null;
    /** @var class-string|null */
    private ?string $targetEntity = null;
    private ?string $template = null;
    /** @var class-string<FormTypeInterface>|null */
    private ?string $formType = null;
    /** @var array<string, mixed> */
    private array $formOptions = [];
    private bool $immutableDate = false;
    private bool $onCreate = true;
    private bool $onEdit = true;
    private bool $editableInList = false;
    private ?string $path = null;
    private bool $locked = false;

    public function __construct(
        public readonly string $name,
        public readonly FieldType $type,
    ) {
        $this->pages = [
            Page::Index->value => !\in_array($type, [FieldType::Textarea, FieldType::RichText, FieldType::Children, FieldType::Blocks], true),
            Page::Detail->value => true,
            Page::Form->value => $type->formType() !== null,
            Page::Filter->value => false,
        ];
        $this->sortable = $type->sortableByDefault();
        $this->searchable = $type->searchableByDefault();
    }

    /** Label shown in headers and forms: plain text or a translation key (domain "messages"). */
    public function label(string $label): self
    {
        return $this->set(fn () => $this->label = $label);
    }

    /** Help text under the form input: plain text or a translation key. */
    public function help(string $help): self
    {
        return $this->set(fn () => $this->help = $help);
    }

    /** Shows the field on the list page only. */
    public function onlyOnIndex(): self
    {
        return $this->only(Page::Index);
    }

    /** Shows the field on the detail page only. */
    public function onlyOnDetail(): self
    {
        return $this->only(Page::Detail);
    }

    /** Shows the field in the create and edit forms only. */
    public function onlyOnForm(): self
    {
        return $this->only(Page::Form);
    }

    /** Shows the field on the list page too (textarea and rich text fields are left out of lists by default). */
    public function showOnIndex(): self
    {
        return $this->set(fn () => $this->pages[Page::Index->value] = true);
    }

    /** Hides the field from the list page. */
    public function hideOnIndex(): self
    {
        return $this->set(fn () => $this->pages[Page::Index->value] = false);
    }

    /** Hides the field from the detail page. */
    public function hideOnDetail(): self
    {
        return $this->set(fn () => $this->pages[Page::Detail->value] = false);
    }

    /** Hides the field from the create and edit forms (read-only field). */
    public function hideOnForm(): self
    {
        return $this->set(fn () => $this->pages[Page::Form->value] = false);
    }

    /** Hides the field from the create form only (set later, or computed). */
    public function hideOnCreate(): self
    {
        return $this->set(fn () => $this->onCreate = false);
    }

    /** Hides the field from the edit form only (set once, when the record is created). */
    public function hideOnEdit(): self
    {
        return $this->set(fn () => $this->onEdit = false);
    }

    /**
     * Lets users change the value from the list page: a click on the cell opens a one-field form (a toggle for a
     * boolean), saved with the edit form's validation and save hooks. Needs edit access; not for image, children,
     * list, rich text and multiple relation fields.
     */
    public function editableInList(bool $editable = true): self
    {
        return $this->set(fn () => $this->editableInList = $editable);
    }

    /** Lets users sort the list by this field (or forbids it with false). Default: on, except textarea and relation. */
    public function sortable(bool $sortable = true): self
    {
        return $this->set(fn () => $this->sortable = $sortable);
    }

    /** Includes the field in the list's search box (or excludes it with false). Default: on for text-like fields. */
    public function searchable(bool $searchable = true): self
    {
        return $this->set(fn () => $this->searchable = $searchable);
    }

    /** Adds a filter for this field to the list's filter panel. */
    public function filterable(bool $filterable = true): self
    {
        return $this->set(fn () => $this->pages[Page::Filter->value] = $this->filterable = $filterable);
    }

    /** Makes the form input required (default: required when the column is not nullable). */
    public function required(bool $required = true): self
    {
        return $this->set(fn () => $this->required = $required);
    }

    /**
     * Values of a choice field: ['value' => 'Label', …], or a backed enum class.
     *
     * @param array<string, string>|class-string<\BackedEnum> $choices
     */
    public function choices(array|string $choices): self
    {
        return $this->set(fn () => $this->choices = $choices);
    }

    /**
     * Edits the field in every content locale, as language tabs (default: on for fields the translation adapter
     * reports, such as #[Gedmo\Translatable] properties).
     */
    public function translatable(bool $translatable = true): self
    {
        return $this->set(fn () => $this->translatable = $translatable);
    }

    /**
     * Edits a relation with a search box that queries the target's admin as you type, instead of a select listing
     * every record. The target entity needs an admin (its scope and access rules apply).
     */
    public function autocomplete(bool $autocomplete = true): self
    {
        return $this->set(fn () => $this->autocomplete = $autocomplete);
    }

    /**
     * Reads and writes the value at this property path instead of the property named like the field, e.g.
     * "extra[size]" for a key of an array (JSON) property: forms, display, CSV import and export use it. Such a
     * field is not sortable, searchable, filterable nor editable in the list (no column to query); date values are
     * kept as YYYY-MM-DD strings.
     */
    public function path(string $path): self
    {
        return $this->set(function () use ($path): void {
            $this->path = $path;
            $this->pages[Page::Form->value] = $this->type->formType() !== null;
        });
    }

    /** Currency of a money field: a fixed ISO code ("EUR"), or with $field the record property holding the code. */
    public function currency(?string $code = null, ?string $field = null): self
    {
        return $this->set(function () use ($code, $field): void {
            $this->currency = $code;
            $this->currencyField = $field;
        });
    }

    /** Folder an image field uploads into, passed to FileStorage (default: the admin's name). */
    public function folder(string $folder): self
    {
        return $this->set(fn () => $this->folder = $folder);
    }

    /** Lets a relation hold several records (many-to-many); edited with a multiple select. */
    public function multiple(bool $multiple = true): self
    {
        return $this->set(fn () => $this->multiple = $multiple);
    }

    /** Twig template displaying the value on the list and detail pages (receives field, value, entity, resource, page). */
    public function template(string $template): self
    {
        return $this->set(fn () => $this->template = $template);
    }

    /**
     * Replaces the form type, and adds or overrides its options.
     *
     * @param class-string<FormTypeInterface>|null $type
     * @param array<string, mixed> $options
     */
    public function form(?string $type = null, array $options = []): self
    {
        return $this->set(function () use ($type, $options): void {
            $this->formType = $type ?? $this->formType;
            $this->formOptions = $options + $this->formOptions;
        });
    }

    /**
     * @internal set by the guesser from Doctrine metadata
     *
     * @param class-string|null $targetEntity
     */
    public function withMetadata(?string $targetEntity, bool $immutableDate): self
    {
        return $this->set(function () use ($targetEntity, $immutableDate): void {
            $this->targetEntity = $targetEntity;
            $this->immutableDate = $immutableDate;
        });
    }

    /** @internal called once Admin::fields() has run */
    public function lock(): void
    {
        $this->locked = true;
    }

    public function getLabel(): ?string
    {
        return $this->label;
    }

    public function getHelp(): ?string
    {
        return $this->help;
    }

    public function isOn(Page $page): bool
    {
        return $this->pages[$page->value] && !($page === Page::Filter && $this->path !== null);
    }

    /** On the create form ($creating) or the edit form: hideOnForm(), hideOnCreate() and hideOnEdit() apply. */
    public function isOnForm(bool $creating): bool
    {
        return $this->pages[Page::Form->value] && ($creating ? $this->onCreate : $this->onEdit);
    }

    /** editableInList() was called, the field is on the edit form and its type can be edited in a table cell. */
    public function isEditableInList(): bool
    {
        return $this->editableInList && $this->path === null && $this->isOnForm(false) && !$this->multiple
            && !\in_array($this->type, [FieldType::Image, FieldType::Children, FieldType::List, FieldType::RichText, FieldType::Blocks], true);
    }

    public function isSortable(): bool
    {
        return $this->sortable && $this->path === null;
    }

    public function isSearchable(): bool
    {
        return $this->searchable && $this->path === null;
    }

    public function isFilterable(): bool
    {
        return $this->filterable && $this->path === null;
    }

    /** Where the value is read and written: path(), or the field's name. */
    public function getPath(): string
    {
        return $this->path ?? $this->name;
    }

    /** path() was called: the value is not a column of its own. */
    public function hasPath(): bool
    {
        return $this->path !== null;
    }

    public function isRequired(): bool
    {
        return $this->required;
    }

    public function isTranslatable(): bool
    {
        return $this->translatable;
    }

    public function isAutocomplete(): bool
    {
        return $this->autocomplete;
    }

    public function getCurrency(): ?string
    {
        return $this->currency;
    }

    public function getCurrencyField(): ?string
    {
        return $this->currencyField;
    }

    public function getFolder(): ?string
    {
        return $this->folder;
    }

    public function isMultiple(): bool
    {
        return $this->multiple;
    }

    /** @return array<string, string>|class-string<\BackedEnum>|null */
    public function getChoices(): array|string|null
    {
        return $this->choices;
    }

    /** @return class-string|null */
    public function getTargetEntity(): ?string
    {
        return $this->targetEntity;
    }

    public function getTemplate(): ?string
    {
        return $this->template;
    }

    /** @return class-string<FormTypeInterface>|null */
    public function getFormType(): ?string
    {
        return $this->formType ?? $this->type->formType();
    }

    /** @return array<string, mixed> */
    public function getFormOptions(): array
    {
        return $this->formOptions;
    }

    public function isImmutableDate(): bool
    {
        return $this->immutableDate;
    }

    private function only(Page $page): self
    {
        return $this->set(function () use ($page): void {
            foreach ([Page::Index, Page::Detail, Page::Form] as $p) {
                $this->pages[$p->value] = $p === $page;
            }
        });
    }

    private function set(\Closure $change): self
    {
        if ($this->locked) {
            throw new \LogicException(\sprintf('Field "%s" can only be configured in Admin::fields().', $this->name));
        }
        $change();

        return $this;
    }
}
