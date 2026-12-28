<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Mcp;

/** A tool offered to connected AI apps; yield them from a ToolProvider. */
final readonly class Tool
{
    /**
     * @param string                                      $name        letters, digits, "_" and "-", 64 at most
     * @param string                                      $description what it does and when to use it, for the AI
     * @param \Closure(array<string, mixed>): array<mixed> $handler    receives the checked arguments, returns the answer; throw ToolError for a mistake the AI can correct
     * @param array<string, array<string, mixed>>         $properties  JSON Schema of each argument
     * @param list<string>                                $required    names of the required arguments
     * @param bool                                        $readOnly    it changes nothing
     * @param string|null                                 $role        role or security attribute the user must have
     * @param string|null                                 $subject     line of the permission table it depends on (an admin's name)
     * @param AccessLevel                                 $level       level this line must have
     */
    public function __construct(
        public string $name,
        public string $description,
        public \Closure $handler,
        public array $properties = [],
        public array $required = [],
        public bool $readOnly = false,
        public ?string $title = null,
        public ?string $role = null,
        public ?string $subject = null,
        public AccessLevel $level = AccessLevel::Read,
    ) {
        if (preg_match('/^[A-Za-z0-9_-]{1,64}$/D', $name) !== 1) {
            throw new \InvalidArgumentException(\sprintf('"%s" is not a valid tool name: letters, digits, "_" and "-", 64 at most.', $name));
        }
    }

    /** @return array<string, mixed> as listed by tools/list */
    public function definition(): array
    {
        return array_filter(['name' => $this->name, 'title' => $this->title]) + [
            'description' => $this->description,
            'inputSchema' => [
                'type' => 'object',
                'properties' => (object) $this->properties,
                'required' => $this->required,
                'additionalProperties' => false,
            ],
            'annotations' => ['readOnlyHint' => $this->readOnly, 'destructiveHint' => false, 'openWorldHint' => false],
        ];
    }
}
