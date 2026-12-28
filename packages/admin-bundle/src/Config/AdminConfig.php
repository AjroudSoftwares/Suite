<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Config;

/**
 * Page settings of one admin, set in Admin::configure(). Locked once configure() has run.
 */
final class AdminConfig
{
    private ?string $sortField = null;
    private string $sortDirection = 'DESC';
    /** @var int<1, 500> */
    private int $perPage = 25;
    /** @var array<string, true> */
    private array $disabled = [];
    private bool $importable = false;
    private readonly AgentRules $agents;
    private ?PublishingRules $publishing = null;
    private ?RevisionRules $revisions = null;
    private ?PreviewRules $preview = null;
    private ?SafeEditingRules $safeEditing = null;
    private ?SourceRules $sources = null;
    private bool $comments = false;
    private ?SearchRules $siteSearch = null;
    private bool $locked = false;

    public function __construct()
    {
        $this->agents = new AgentRules();
    }

    /** Sort applied when the user has not chosen one. Default: identifier, newest first. */
    public function defaultSort(string $field, string $direction = 'ASC'): self
    {
        $this->assertUnlocked();
        $this->sortField = $field;
        $this->sortDirection = strtoupper($direction) === 'DESC' ? 'DESC' : 'ASC';

        return $this;
    }

    /** Rows per list page (default 25, between 1 and 500). */
    public function perPage(int $perPage): self
    {
        $this->assertUnlocked();
        $this->perPage = max(1, min(500, $perPage));

        return $this;
    }

    /** Removes pages: their routes return 403 and their buttons are hidden. The list cannot be disabled. */
    public function disable(Action ...$actions): self
    {
        $this->assertUnlocked();
        foreach ($actions as $action) {
            if ($action !== Action::Index && $action !== Action::Autocomplete) {
                $this->disabled[$action->value] = true;
            }
        }

        return $this;
    }

    /** Adds "Import" to the list: rows of a CSV file become records through the create form (mapping, check, import). */
    public function importable(bool $importable = true): self
    {
        $this->assertUnlocked();
        $this->importable = $importable;

        return $this;
    }

    /** What AI apps connected through the MCP module may do with these records (protected fields, drafts). */
    public function agents(): AgentRules
    {
        return $this->agents;
    }

    /**
     * Publishes the records through a workflow (draft, in_review, approved, published), kept in this property. Needs
     * ajroud_admin.publishing: true.
     */
    public function publishing(string $field): PublishingRules
    {
        $this->assertUnlocked();

        return $this->publishing = new PublishingRules($field);
    }

    public function getPublishing(): ?PublishingRules
    {
        return $this->publishing;
    }

    /**
     * Keeps the last versions of each record: who changed what and when, compared and restored from the record's page.
     * Needs ajroud_admin.publishing: true.
     *
     * @param int          $keep   versions kept for each record; older ones are deleted
     * @param list<string> $except fields that are never stored in the history
     */
    public function revisions(int $keep = 50, array $except = []): self
    {
        $this->assertUnlocked();
        $this->revisions = new RevisionRules($keep, $except);

        return $this;
    }

    public function getRevisions(): ?RevisionRules
    {
        return $this->revisions;
    }

    /**
     * Gives signed links that show a record on the site before it is published. Needs ajroud_admin.publishing: true.
     *
     * @param string                                         $route      route of the public page
     * @param \Closure(object, string): array<string, mixed> $parameters its parameters, from the record and the language
     */
    public function preview(string $route, \Closure $parameters): self
    {
        $this->assertUnlocked();
        $this->preview = new PreviewRules($route, $parameters);

        return $this;
    }

    public function getPreview(): ?PreviewRules
    {
        return $this->preview;
    }

    /**
     * Protects the edit form: warns when somebody else changed the same field or has the record open, and keeps what
     * is typed until it is saved. Needs ajroud_admin.editing: true.
     */
    public function safeEditing(bool $autosave = true): self
    {
        $this->assertUnlocked();
        $this->safeEditing = new SafeEditingRules($autosave);

        return $this;
    }

    public function getSafeEditing(): ?SafeEditingRules
    {
        return $this->safeEditing;
    }

    /**
     * Gives each record a list of sources that its texts cite with [^1]. Needs ajroud_admin.sources: true.
     *
     * @param bool $required nothing is published without a source
     */
    public function sources(bool $required = false): self
    {
        $this->assertUnlocked();
        $this->sources = new SourceRules($required);

        return $this;
    }

    /** Lets the team comment on a record, one of its fields or a passage; never public. Needs ajroud_admin.comments: true. */
    public function comments(): self
    {
        $this->assertUnlocked();
        $this->comments = true;

        return $this;
    }

    /**
     * Keeps the search engine of your site up to date with the public texts of these fields, in every language.
     * Needs ajroud_admin.search.
     *
     * @param non-empty-list<string>                $fields  the most important first
     * @param (\Closure(object, string): bool)|null $visible whether visitors may read a record in a language; may be left out with publishing(), which knows
     */
    public function siteSearch(array $fields, ?\Closure $visible = null): self
    {
        $this->assertUnlocked();
        $this->siteSearch = new SearchRules($fields, $visible);

        return $this;
    }

    public function getSiteSearch(): ?SearchRules
    {
        return $this->siteSearch;
    }

    public function hasComments(): bool
    {
        return $this->comments;
    }

    public function getSources(): ?SourceRules
    {
        return $this->sources;
    }

    /**
     * @internal
     *
     * @return array<string, string> modules this admin needs => the setting that asks for it
     */
    public function neededModules(): array
    {
        return array_filter([
            'publishing' => match (true) {
                $this->publishing !== null => 'publishing',
                $this->revisions !== null => 'revisions',
                $this->preview !== null => 'preview',
                default => null,
            },
            'editing' => $this->safeEditing !== null ? 'safeEditing' : null,
            'sources' => $this->sources !== null ? 'sources' : null,
            'comments' => $this->comments ? 'comments' : null,
            'search' => $this->siteSearch !== null ? 'siteSearch' : null,
        ]);
    }

    public function isImportable(): bool
    {
        return $this->importable && $this->isEnabled(Action::New);
    }

    public function sortField(): ?string
    {
        return $this->sortField;
    }

    public function sortDirection(): string
    {
        return $this->sortDirection;
    }

    /** @return int<1, 500> */
    public function getPerPage(): int
    {
        return $this->perPage;
    }

    public function isEnabled(Action $action): bool
    {
        return !isset($this->disabled[$action->value]);
    }

    /** @internal called by the bundle once configure() has run */
    public function lock(): self
    {
        $this->locked = true;
        $this->agents->lock();
        $this->publishing?->lock();

        return $this;
    }

    private function assertUnlocked(): void
    {
        if ($this->locked) {
            throw new \LogicException('The admin configuration can only be changed in Admin::configure().');
        }
    }
}
