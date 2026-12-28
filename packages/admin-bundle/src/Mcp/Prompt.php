<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Mcp;

/** A ready-made request people can pick in their AI app; yield them from a PromptProvider. */
final readonly class Prompt
{
    /**
     * @param \Closure(array<string, string>): string                                    $text      receives the arguments, returns what is said to the AI
     * @param list<array{name: string, description?: string, required?: bool, title?: string}> $arguments
     * @param string|null $role    role or security attribute the user must have
     * @param string|null $subject line of the permission table it depends on (an admin's name)
     */
    public function __construct(
        public string $name,
        public string $description,
        public \Closure $text,
        public array $arguments = [],
        public ?string $title = null,
        public ?string $role = null,
        public ?string $subject = null,
    ) {
    }

    /** @return array<string, mixed> as listed by prompts/list */
    public function definition(): array
    {
        return array_filter(['name' => $this->name, 'title' => $this->title]) + ['description' => $this->description, 'arguments' => $this->arguments];
    }
}
