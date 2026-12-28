<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Media;

use AjroudSoftwares\AdminBundle\Datagrid\TextSearch;
use AjroudSoftwares\AdminBundle\Media\Entity\Media;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\Pagination\Paginator;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;

/**
 * The images of the library: their alternative text, credit and licence, for the pages of your site.
 * See docs/how-to/media-library.md.
 */
final readonly class MediaLibrary
{
    /** @internal */
    public const int PER_PAGE = 40;

    public function __construct(private EntityManagerInterface $manager, private ?TokenStorageInterface $tokens = null)
    {
    }

    /** What the library knows about the file an image field holds. */
    public function of(?string $file): ?Media
    {
        return $file === null || $file === '' ? null : $this->manager->getRepository(Media::class)->findOneBy(['file' => $file]);
    }

    /** Puts a file already in the storage into the library (once): for code of the app that imports images. */
    public function add(string $file, string $name = ''): Media
    {
        $media = $this->of($file);
        if ($media === null) {
            $media = new Media($file, mb_substr($name !== '' ? $name : basename($file), 0, 255), $this->tokens?->getToken()?->getUserIdentifier());
            $this->manager->persist($media);
            $this->manager->flush();
        }

        return $media;
    }

    /** @internal */
    public function find(int $id): ?Media
    {
        return $this->manager->find(Media::class, $id);
    }

    /**
     * @internal
     *
     * @return array{list<Media>, int} a page, and how many there are
     */
    public function search(string $text, bool $undescribed, int $page): array
    {
        $query = $this->manager->createQueryBuilder()->select('m')->from(Media::class, 'm')
            ->orderBy('m.id', 'DESC')->setFirstResult(($page - 1) * self::PER_PAGE)->setMaxResults(self::PER_PAGE);
        if (TextSearch::bind($query, 'text', $text)) {
            $query->andWhere("m.search LIKE :text ESCAPE '!'"); // stored normalized
        }
        if ($undescribed) {
            $query->andWhere('m.described = false');
        }
        $result = new Paginator($query, false);
        $items = [];
        foreach ($result as $media) {
            if ($media instanceof Media) {
                $items[] = $media;
            }
        }

        return [$items, \count($result)];
    }

    /** @internal */
    public function save(): void
    {
        $this->manager->flush();
    }

    /** @internal the file itself is deleted by RecordFiles, once nothing uses it */
    public function remove(Media $media): void
    {
        $this->manager->remove($media);
        $this->manager->flush();
    }
}
