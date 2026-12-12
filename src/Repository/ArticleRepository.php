<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Article;
use DateTimeImmutable;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Exception\TableNotFoundException;
use Doctrine\DBAL\Types\Types;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Article>
 */
class ArticleRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Article::class);
    }

    /**
     * Newest first, in the current language (articles not translated into it are left out).
     * Empty while the migration has not run: migrations are run by hand after a deploy, and the menu calls this.
     *
     * @return Article[]
     */
    public function findPublished(): array
    {
        try {
            $articles = $this->createQueryBuilder('a')
                ->where('a.publishedAt <= :now')
                ->setParameter('now', new DateTimeImmutable(), Types::DATETIME_IMMUTABLE)
                ->orderBy('a.publishedAt', 'DESC')
                ->addOrderBy('a.id', 'DESC')
                ->getQuery()
                ->getResult();
        } catch (TableNotFoundException) {
            return [];
        }

        return array_values(array_filter($articles, static fn(Article $article) => trim((string) $article->getTitle()) !== ''));
    }
}
