<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Resource;

use AjroudSoftwares\AdminBundle\Config\ActionScope;

/**
 * A custom action of an admin, from #[AsAction], resolved when the container is compiled.
 * `name` is the method name in kebab case; it appears in the URL (/<admin>/action/<name>).
 */
final readonly class ActionMetadata
{
    public function __construct(
        public string $name,
        public string $method,
        public ActionScope $scope,
        public string $label,
        public ?string $icon,
        public bool $confirm,
        public ?string $role,
        public string $style,
        /** service id of the admin extension declaring it, null for the admin's own actions */
        public ?string $extension = null,
        /** #[AsAction(readOnly: true)]: it changes nothing, so seeing the record is enough to run it */
        public bool $readOnly = false,
        /** translation domain of the label */
        public string $domain = 'messages',
    ) {
    }

    /** Batch actions always ask before running on several records. */
    public function needsConfirmation(): bool
    {
        return $this->confirm || $this->scope === ActionScope::Batch;
    }

    /**
     * @param array{name: string, method: string, scope: string, label: string, icon: ?string, confirm: bool, role: ?string, style: string, extension?: ?string, readOnly?: bool, domain?: string} $data
     */
    public static function fromArray(array $data): self
    {
        return new self($data['name'], $data['method'], ActionScope::from($data['scope']), $data['label'], $data['icon'], $data['confirm'], $data['role'], $data['style'], $data['extension'] ?? null, $data['readOnly'] ?? false, $data['domain'] ?? 'messages');
    }
}
