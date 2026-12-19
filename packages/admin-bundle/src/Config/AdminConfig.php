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
    private bool $locked = false;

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

        return $this;
    }

    private function assertUnlocked(): void
    {
        if ($this->locked) {
            throw new \LogicException('The admin configuration can only be changed in Admin::configure().');
        }
    }
}
