<?php

declare(strict_types=1);

namespace App\EventListener;

use App\Entity\Attachment;
use App\Service\Attachments;
use App\Service\UploadService;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\Events;
use League\Flysystem\FilesystemException;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\AutowireLocator;

/** A deleted record takes its attachments along; their files go after the commit, so a refused deletion keeps them. */
#[AsDoctrineListener(event: Events::onFlush)]
#[AsDoctrineListener(event: Events::postFlush)]
final class AttachmentCleanupListener
{
    /** @var list<string> */
    private array $paths = [];

    /** @param ContainerInterface $services lazy: both need the entity manager this listener belongs to */
    public function __construct(
        #[AutowireLocator([Attachments::class, UploadService::class])]
        private readonly ContainerInterface $services,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function onFlush(OnFlushEventArgs $args): void
    {
        $this->paths = [];
        $em = $args->getObjectManager();
        $deletions = $em->getUnitOfWork()->getScheduledEntityDeletions();
        if ($deletions === []) {
            return;
        }
        $attachments = $this->services->get(Attachments::class);
        foreach ($deletions as $entity) {
            foreach ($entity instanceof Attachment ? [$entity] : $attachments->of($entity) ?? [] as $attachment) {
                $em->remove($attachment);
                $this->paths[] = $attachment->getPath();
            }
        }
    }

    public function postFlush(): void
    {
        $paths = array_unique($this->paths);
        $this->paths = [];
        if ($paths === []) {
            return;
        }
        foreach ($paths as $path) {
            try {
                $this->services->get(UploadService::class)->deletePrivate($path);
            } catch (FilesystemException $e) { // the record is already deleted
                $this->logger->error('The attachment "{file}" could not be deleted: {error}', ['file' => $path, 'error' => $e->getMessage()]);
            }
        }
    }
}
