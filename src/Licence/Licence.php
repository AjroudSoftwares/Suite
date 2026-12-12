<?php

declare(strict_types=1);

namespace App\Licence;

/**
 * An Enterprise licence (docs/10-editions-plan.md §5): who, which modules, until when. Read from a signed key
 * by LicenceVerifier; never created from user input otherwise.
 *
 * Key format: base64url(JSON payload) "." base64url(Ed25519 signature of the payload), made by tools/licence.php.
 */
final readonly class Licence
{
    /**
     * @param list<string> $modules module names, or ["*"] for every Enterprise module
     */
    public function __construct(
        public string $id,
        public string $customer,
        public array $modules,
        public \DateTimeImmutable $expires,
        public int $installs = 1,
    ) {
    }

    public function covers(string $module): bool
    {
        return \in_array('*', $this->modules, true) || \in_array($module, $this->modules, true);
    }

    public function isExpired(?\DateTimeImmutable $now = null): bool
    {
        return $this->expires < ($now ?? new \DateTimeImmutable('today'));
    }

    /** @param array<mixed> $data */
    public static function fromArray(array $data): self
    {
        $modules = $data['modules'] ?? null;
        if (!\is_string($data['id'] ?? null) || !\is_string($data['customer'] ?? null) || !\is_array($modules) || !\is_string($data['expires'] ?? null)) {
            throw new InvalidLicence('The licence content is incomplete.');
        }
        $expires = \DateTimeImmutable::createFromFormat('!Y-m-d', $data['expires']);
        if ($expires === false) {
            throw new InvalidLicence('The licence expiry date is invalid.');
        }

        return new self($data['id'], $data['customer'], array_values(array_filter($modules, \is_string(...))), $expires, \is_int($data['installs'] ?? null) ? $data['installs'] : 1);
    }

    /** @return array{id: string, customer: string, modules: list<string>, expires: string, installs: int} */
    public function toArray(): array
    {
        return ['id' => $this->id, 'customer' => $this->customer, 'modules' => $this->modules, 'expires' => $this->expires->format('Y-m-d'), 'installs' => $this->installs];
    }
}
