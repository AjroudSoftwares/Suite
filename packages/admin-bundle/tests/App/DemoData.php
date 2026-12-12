<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Tests\App;

use App\Entity\Article;
use App\Entity\ArticleStatus;
use App\Entity\Category;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;

/** Recreates the demo database: 3 categories, 25 visible articles and 1 archived one. */
final class DemoData
{
    public static function load(EntityManagerInterface $em): void
    {
        $tool = new SchemaTool($em);
        $metadata = $em->getMetadataFactory()->getAllMetadata();
        $tool->dropSchema($metadata);
        $tool->createSchema($metadata);

        $categories = [];
        foreach (['News', 'Guides', 'Releases'] as $name) {
            $em->persist($categories[] = (new Category())->setName($name));
        }
        for ($i = 1; $i <= 25; ++$i) {
            $em->persist((new Article())
                ->setTitle(\sprintf('Article %02d', $i))
                ->setSummary($i % 3 === 0 ? null : "Summary of article $i.\nSecond line.")
                ->setStatus($i % 4 === 0 ? ArticleStatus::Draft : ArticleStatus::Published)
                ->setFeatured($i % 5 === 0)
                ->setPublishedAt(new \DateTimeImmutable(\sprintf('2026-11-%02d 10:00', $i)))
                ->setCategory($categories[$i % 3]));
        }
        $em->persist((new Article())->setTitle('Old archived article')->setStatus(ArticleStatus::Archived));
        $em->flush();
        $em->clear();
    }
}
