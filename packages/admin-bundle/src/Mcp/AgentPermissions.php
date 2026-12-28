<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Mcp;

use AjroudSoftwares\AdminBundle\Mcp\Entity\AgentPermission;
use Doctrine\DBAL\Exception\TableNotFoundException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Contracts\Service\ResetInterface;

/** What connected AI apps may do with each subject (an admin, by default). Nothing until a person opens it. */
final class AgentPermissions implements ResetInterface
{
    /** @var array<string, AccessLevel>|null */
    private ?array $levels = null;

    public function __construct(private readonly EntityManagerInterface $manager, private readonly PermissionSubjects $subjects)
    {
    }

    public function level(string $subject): AccessLevel
    {
        $allowed = $this->subjects->subjects()[$subject]['levels'] ?? [];

        return self::limit($this->stored()[$subject] ?? AccessLevel::None, $allowed);
    }

    public function allows(string $subject, AccessLevel $needed): bool
    {
        return $this->level($subject)->includes($needed);
    }

    /** @return array<string, array{label: string, levels: list<AccessLevel>, level: AccessLevel}> */
    public function table(): array
    {
        $table = [];
        foreach ($this->subjects->subjects() as $name => $subject) {
            $table[$name] = $subject + ['level' => self::limit($this->stored()[$name] ?? AccessLevel::None, $subject['levels'])];
        }

        return $table;
    }

    /** @param array<string, string|AccessLevel> $levels by subject; unknown subjects and levels are ignored */
    public function save(array $levels): void
    {
        $subjects = $this->subjects->subjects();
        foreach ($levels as $name => $level) {
            $level = \is_string($level) ? AccessLevel::tryFrom($level) : $level;
            if ($level === null || !isset($subjects[$name])) {
                continue;
            }
            $level = self::limit($level, $subjects[$name]['levels']);
            $permission = $this->manager->find(AgentPermission::class, $name);
            if ($permission === null) {
                $this->manager->persist(new AgentPermission($name, $level));
            } else {
                $permission->setLevel($level);
            }
        }
        $this->manager->flush();
        $this->levels = null;
    }

    public function reset(): void
    {
        $this->levels = null;
    }

    /**
     * The highest allowed level that does not exceed the given one.
     *
     * @param list<AccessLevel> $allowed
     */
    private static function limit(AccessLevel $level, array $allowed): AccessLevel
    {
        $limited = AccessLevel::None;
        foreach ($allowed as $candidate) {
            if ($level->includes($candidate) && $candidate->includes($limited)) {
                $limited = $candidate;
            }
        }

        return $limited;
    }

    /** @return array<string, AccessLevel> */
    private function stored(): array
    {
        if ($this->levels === null) {
            $this->levels = [];
            try {
                foreach ($this->manager->getRepository(AgentPermission::class)->findAll() as $permission) {
                    $this->levels[$permission->getSubject()] = $permission->getLevel();
                }
            } catch (TableNotFoundException) {
                // migration not run yet: everything stays closed
            }
        }

        return $this->levels;
    }
}
