<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Config;

/**
 * What AI apps may do with the records of one admin, set in Admin::configure() with $config->agents(). It narrows what
 * a person grants on the "AI apps" page, never widens it. Without the MCP module it has no effect.
 */
final class AgentRules
{
    /** @var array<string, true> */
    private array $protected = [];
    /** @var array<string, true> */
    private array $hidden = [];
    private ?\Closure $draft = null;
    private ?\Closure $public = null;
    private bool $locked = false;

    /** Fields AI apps can read but never set: status, publication date, roles… */
    public function protect(string ...$fields): self
    {
        $this->assertUnlocked();
        $this->protected += array_fill_keys($fields, true);

        return $this;
    }

    /** Fields AI apps neither see nor set. */
    public function hide(string ...$fields): self
    {
        $this->assertUnlocked();
        $this->hidden += array_fill_keys($fields, true);

        return $this;
    }

    /**
     * Prepares a record an AI app creates with the "drafts" level, before its values are applied.
     *
     * @param \Closure(never): mixed $prepare receives the new record
     */
    public function draft(\Closure $prepare): self
    {
        $this->assertUnlocked();
        $this->draft = $prepare;

        return $this;
    }

    /**
     * Says when a record is publicly visible. With the "drafts" level, a change to such a record waits for a person.
     * Without it, every record counts as public, so every change waits.
     *
     * @param \Closure(never): bool $test receives the record
     */
    public function publicWhen(\Closure $test): self
    {
        $this->assertUnlocked();
        $this->public = $test;

        return $this;
    }

    public function isProtected(string $field): bool
    {
        return isset($this->protected[$field]);
    }

    public function isHidden(string $field): bool
    {
        return isset($this->hidden[$field]);
    }

    public function prepareDraft(object $record): void
    {
        if ($this->draft !== null) {
            ($this->draft)($record);
        }
    }

    public function isPublic(object $record): bool
    {
        return $this->public === null || ($this->public)($record) !== false;
    }

    /** @internal called by AdminConfig::lock() */
    public function lock(): void
    {
        $this->locked = true;
    }

    private function assertUnlocked(): void
    {
        if ($this->locked) {
            throw new \LogicException('The rules for AI apps can only be changed in Admin::configure().');
        }
    }
}
