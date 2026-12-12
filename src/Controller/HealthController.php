<?php

declare(strict_types=1);

namespace App\Controller;

use App\Backup\DatabaseBackup;
use App\Storage\Storages;
use Doctrine\DBAL\Connection;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;

/**
 * For uptime monitors and App Service's health check: 200 when the site can serve pages, 503 when the database is
 * unreachable. Says only which check failed, never why (it is public). No session, never cached.
 */
final class HealthController
{
    private const int MIN_FREE_BYTES = 200 * 1024 * 1024;
    private const int MAX_BACKUP_AGE = 36 * 3600; // nightly job + margin

    public function __construct(
        private readonly Connection $connection,
        private readonly DatabaseBackup $backups,
        private readonly Storages $storages,
        private readonly CacheInterface $cache,
    ) {
    }

    #[Route(path: '/health', name: 'health', methods: ['GET', 'HEAD'])]
    public function __invoke(): JsonResponse
    {
        $checks = ['database' => $this->database()];
        if ($checks['database']) {
            $checks['disk'] = $this->disk();
            $checks['backup'] = $this->backup();
        }
        // Cloud storage (uploads or off-site backups, cloud module): one remote call a minute at most.
        if ($this->storages->usesCloud() || $this->backups->isOffsiteConfigured()) {
            $checks['storage'] = $this->cache->get('health_storage', function (ItemInterface $item): bool {
                $item->expiresAfter(60);

                return $this->storages->isCloudHealthy() && $this->backups->isOffsiteHealthy();
            });
        }
        $status = !$checks['database'] ? 'down' : (\in_array(false, $checks, true) ? 'degraded' : 'ok');
        $response = new JsonResponse(
            ['status' => $status, 'checks' => array_map(static fn (bool $ok): string => $ok ? 'ok' : 'failing', $checks)],
            $status === 'down' ? 503 : 200,
        );
        $response->headers->set('Cache-Control', 'no-store');
        $response->headers->set('X-Robots-Tag', 'noindex');

        return $response;
    }

    private function database(): bool
    {
        try {
            return (int) $this->connection->fetchOne('SELECT 1') === 1;
        } catch (\Throwable) {
            return false;
        }
    }

    private function disk(): bool
    {
        $path = $this->backups->databasePath();
        $free = $path === null ? false : @disk_free_space(\dirname($path));

        return $path === null || ($free !== false && $free > self::MIN_FREE_BYTES);
    }

    /** A local backup from the last 36 hours (only where there is a database file to back up). */
    private function backup(): bool
    {
        if ($this->backups->databasePath() === null) {
            return true;
        }
        $latest = $this->backups->localBackups()[0]['date'] ?? 0;

        return $latest > time() - self::MAX_BACKUP_AGE;
    }
}
