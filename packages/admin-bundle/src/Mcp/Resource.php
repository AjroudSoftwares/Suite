<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Mcp;

/** A text connected AI apps can read; yield them from a ResourceProvider. */
final readonly class Resource
{
    /**
     * @param string             $uri         its address, with a scheme of yours ("guide://style"); it need not exist on the web
     * @param string             $name        short name, shown to people
     * @param string             $description what it holds and when to read it, for the AI
     * @param \Closure(): string $text        gives the text, asked for only when it is read
     * @param string|null        $role        role or security attribute the user must have
     * @param string|null        $subject     line of the permission table it depends on (an admin's name)
     */
    public function __construct(
        public string $uri,
        public string $name,
        public string $description,
        public \Closure $text,
        public string $mimeType = 'text/markdown',
        public ?string $role = null,
        public ?string $subject = null,
    ) {
        if (preg_match('#^[a-z][a-z0-9+.-]*:[^\s\x00-\x1F]+$#Di', $uri) !== 1 || \strlen($uri) > 500) {
            throw new \InvalidArgumentException(\sprintf('"%s" is not a valid resource address: it needs a scheme, as in "guide://style".', $uri));
        }
    }

    /** @return array<string, string> as listed by resources/list */
    public function definition(): array
    {
        return ['uri' => $this->uri, 'name' => $this->name, 'title' => $this->name, 'description' => $this->description, 'mimeType' => $this->mimeType];
    }
}
