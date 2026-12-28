<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Mcp\Server;

use AjroudSoftwares\AdminBundle\Mcp\CurrentAgent;
use AjroudSoftwares\AdminBundle\Mcp\Entity\AgentCall;
use Doctrine\DBAL\Exception as DbalException;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;

/**
 * Records each tool call: app, user, tool, record, names of the fields. Never a value: names are kept only when they
 * look like names. Written straight to the database, so it never saves a record a tool left unsaved.
 *
 * @internal
 */
final readonly class ActivityLog
{
    private const string KEEP = '-90 days';
    private const string NAME = '/^[A-Za-z0-9_.-]{1,64}$/D';

    public function __construct(private EntityManagerInterface $manager, private CurrentAgent $agent, private LoggerInterface $logger)
    {
    }

    /** @param array<mixed> $arguments only their names are used */
    public function add(string $tool, mixed $subject, mixed $record, array $arguments, bool $failed): void
    {
        $connection = $this->manager->getConnection();
        try {
            $connection->insert('mcp_call', [
                'created_at' => new \DateTimeImmutable(),
                'app' => mb_substr($this->agent->app(), 0, 200),
                'username' => mb_substr($this->agent->username(), 0, 180),
                'tool' => $tool,
                'subject' => self::name($subject),
                'record' => self::name($record),
                'fields' => self::fields($arguments),
                'failed' => $failed,
            ], ['created_at' => Types::DATETIME_IMMUTABLE, 'fields' => Types::JSON, 'failed' => Types::BOOLEAN]);
            if (random_int(1, 100) === 1) {
                $connection->executeStatement('DELETE FROM mcp_call WHERE created_at < ?', [new \DateTimeImmutable(self::KEEP)], [Types::DATETIME_IMMUTABLE]);
            }
        } catch (DbalException $e) { // the call itself is done: do not make the app repeat it
            $this->logger->error('AI apps: a call of "{tool}" could not be logged: {error}', ['tool' => $tool, 'error' => $e->getMessage()]);
        }
    }

    /** @return list<AgentCall> newest first */
    public function latest(int $limit): array
    {
        return $this->manager->getRepository(AgentCall::class)->findBy([], ['id' => 'DESC'], $limit);
    }

    /**
     * Names of the arguments, and of the fields inside those that hold several (values, data…).
     *
     * @param array<mixed> $arguments
     *
     * @return list<string>
     */
    private static function fields(array $arguments): array
    {
        $names = [];
        foreach ($arguments as $name => $value) {
            foreach (\is_array($value) && !array_is_list($value) ? array_keys($value) : [$name] as $field) {
                $names[] = self::name($field);
            }
        }

        return \array_slice(array_values(array_filter($names, static fn (?string $name): bool => $name !== null && $name !== 'id')), 0, 50);
    }

    private static function name(mixed $value): ?string
    {
        $value = \is_int($value) ? (string) $value : $value;

        return \is_string($value) && preg_match(self::NAME, $value) === 1 ? $value : null;
    }
}
