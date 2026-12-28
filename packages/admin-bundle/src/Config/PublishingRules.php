<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Config;

/**
 * How the records of one admin are published, set in Admin::configure() with $config->publishing('status').
 * Without more settings: draft, in_review, approved, published.
 */
final class PublishingRules
{
    private bool $perLanguage = false;
    private ?string $workflow = null;
    /** @var non-empty-list<string> */
    private array $live = ['published'];
    private bool $schedulable = false;
    private bool $locked = false;

    /** @param string $field the record's own property holding its state (a string or a backed enum) */
    public function __construct(public readonly string $field)
    {
    }

    /** One state for each content language: English can be online while Arabic is still a draft. */
    public function perLanguage(bool $perLanguage = true): self
    {
        $this->assertUnlocked();
        $this->perLanguage = $perLanguage;

        return $this;
    }

    /**
     * Uses a state machine of the app (framework.workflows) instead of the built-in one.
     *
     * @param string $live places in which a record is public
     */
    public function workflow(string $name, string ...$live): self
    {
        $this->assertUnlocked();
        $live = array_values($live);
        if ($live === []) {
            throw new \InvalidArgumentException(\sprintf('Say which places of the workflow "%s" are public: ->workflow(\'%1$s\', \'published\').', $name));
        }
        $this->workflow = $name;
        $this->live = $live;

        return $this;
    }

    /** Lets those who may publish choose a time for it. Something must run admin:publishing:run regularly. */
    public function schedulable(bool $schedulable = true): self
    {
        $this->assertUnlocked();
        $this->schedulable = $schedulable;

        return $this;
    }

    public function isSchedulable(): bool
    {
        return $this->schedulable;
    }

    public function isPerLanguage(): bool
    {
        return $this->perLanguage;
    }

    /** Name of the app's workflow; null for the built-in one. */
    public function getWorkflow(): ?string
    {
        return $this->workflow;
    }

    /** @return non-empty-list<string> */
    public function livePlaces(): array
    {
        return $this->live;
    }

    public function isLive(string $place): bool
    {
        return \in_array($place, $this->live, true);
    }

    /**
     * Whether one of these places is public.
     *
     * @param array<mixed> $places
     */
    public function reaches(array $places): bool
    {
        return array_any($places, fn (mixed $place): bool => \in_array($place, $this->live, true));
    }

    /** @internal called by AdminConfig::lock() */
    public function lock(): void
    {
        $this->locked = true;
    }

    private function assertUnlocked(): void
    {
        if ($this->locked) {
            throw new \LogicException('The publishing rules can only be changed in Admin::configure().');
        }
    }
}
