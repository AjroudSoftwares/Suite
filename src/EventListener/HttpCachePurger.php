<?php

declare(strict_types=1);

namespace App\EventListener;

use App\Entity\PublicContent;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\Event\PostFlushEventArgs;
use Doctrine\ORM\Events;
use Gedmo\Translatable\Entity\MappedSuperclass\AbstractTranslation;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\ConsoleEvents;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Filesystem\Exception\IOExceptionInterface;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpKernel\KernelEvents;

/** Empties the HTTP cache when content shown on public pages changes, so admin edits are visible at once. */
#[AsDoctrineListener(event: Events::onFlush)]
#[AsDoctrineListener(event: Events::postFlush)]
final class HttpCachePurger
{
    /** Public content entities (core and modules), and the translations of translatable ones. */
    private const CONTENT = [PublicContent::class, AbstractTranslation::class];

    private bool $purge = false;
    private bool $purgeAgain = false;

    public function __construct(
        #[Autowire(param: 'app.http_cache_dir')]
        private readonly string $cacheDir,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function onFlush(OnFlushEventArgs $args): void
    {
        $unit = $args->getObjectManager()->getUnitOfWork();
        $collections = [...$unit->getScheduledCollectionUpdates(), ...$unit->getScheduledCollectionDeletions()];
        $changed = [
            ...$unit->getScheduledEntityInsertions(),
            ...$unit->getScheduledEntityUpdates(),
            ...$unit->getScheduledEntityDeletions(),
            ...array_map(static fn($collection) => $collection->getOwner(), $collections),
        ];
        foreach ($changed as $entity) {
            foreach (self::CONTENT as $class) {
                if ($entity instanceof $class) {
                    $this->purge = true;

                    return;
                }
            }
        }
    }

    public function postFlush(PostFlushEventArgs $args): void
    {
        if (!$this->purge) {
            return;
        }
        $this->purge = false;
        // Flushed inside a transaction (the admin's forms): until it is committed, a visitor's request may put the old
        // page back in the cache, so empty it once more at the end.
        $this->purgeAgain = $this->purgeAgain || $args->getObjectManager()->getConnection()->isTransactionActive();
        $this->clear();
    }

    #[AsEventListener(KernelEvents::RESPONSE)]
    #[AsEventListener(ConsoleEvents::TERMINATE)]
    public function afterCommit(): void
    {
        if ($this->purgeAgain) {
            $this->purgeAgain = false;
            $this->clear();
        }
    }

    private function clear(): void
    {
        try {
            new Filesystem()->remove($this->cacheDir);
        } catch (IOExceptionInterface $e) {
            // Not critical: entries expire on their own (PublicCacheSubscriber::TTL).
            $this->logger->warning('HTTP cache purge failed', ['error' => $e->getMessage()]);
        }
    }
}
