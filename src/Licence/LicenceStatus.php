<?php

declare(strict_types=1);

namespace App\Licence;

use App\Module\Edition;
use App\Module\Modules;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * The licence of this install and what it covers. The key comes from the SUITE_LICENCE setting (App Setting,
 * environment) or the file var/data/licence.key (Docker). Without a valid licence, Enterprise modules keep working:
 * the admin shows a warning (docs/10-editions-plan.md §5: a contract, not DRM).
 */
final class LicenceStatus
{
    public const string FILE = 'var/data/licence.key';

    private bool $loaded = false;
    private ?Licence $licence = null;
    private ?string $error = null;

    public function __construct(
        private readonly LicenceVerifier $verifier,
        private readonly Modules $modules,
        #[Autowire(env: 'default::SUITE_LICENCE')]
        private readonly ?string $key,
        #[Autowire('%kernel.project_dir%')]
        private readonly string $projectDir,
    ) {
    }

    public function licence(): ?Licence
    {
        $this->load();

        return $this->licence;
    }

    /** Why the key was refused, or null. */
    public function error(): ?string
    {
        $this->load();

        return $this->error;
    }

    public function hasKey(): bool
    {
        return $this->rawKey() !== null;
    }

    /** The licence key as configured (sent by LicenceCheckIn), or null. */
    public function key(): ?string
    {
        return $this->rawKey();
    }

    /**
     * The licence server's last answer (LicenceCheckIn), or null: status, latest version, when it was checked.
     *
     * @return array<string, mixed>|null
     */
    public function serverAnswer(): ?array
    {
        $file = $this->projectDir . '/' . LicenceCheckIn::FILE;
        $data = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;

        return \is_array($data) ? $data : null;
    }

    /** The licence server says this licence was revoked or replaced: treated like no licence (a warning, nothing blocked). */
    public function isRevoked(): bool
    {
        $answer = $this->serverAnswer();
        $licence = $this->licence();

        return $licence !== null && $answer !== null && ($answer['licence'] ?? null) === $licence->id
            && \in_array($answer['status'] ?? null, ['revoked', 'superseded'], true);
    }

    /** @return list<string> Enterprise modules installed but not covered by a valid, unexpired licence */
    public function unlicensedModules(): array
    {
        $licence = $this->isRevoked() ? null : $this->licence();
        $missing = [];
        foreach ($this->modules->all() as $name => $module) {
            if ($module->edition() === Edition::Enterprise && ($licence === null || $licence->isExpired() || !$licence->covers($name))) {
                $missing[] = $name;
            }
        }

        return $missing;
    }

    /** The admin warns when this is true. */
    public function needsAttention(): bool
    {
        return $this->unlicensedModules() !== [];
    }

    private function load(): void
    {
        if ($this->loaded) {
            return;
        }
        $this->loaded = true;
        $key = $this->rawKey();
        if ($key === null) {
            return;
        }
        try {
            $this->licence = $this->verifier->verify($key);
        } catch (InvalidLicence $e) {
            $this->error = $e->getMessage();
        }
    }

    private function rawKey(): ?string
    {
        $key = trim((string) $this->key);
        if ($key === '' && is_file($file = $this->projectDir . '/' . self::FILE)) {
            $key = trim((string) file_get_contents($file));
        }

        return $key !== '' ? $key : null;
    }
}
