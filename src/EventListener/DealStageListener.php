<?php

declare(strict_types=1);

namespace App\EventListener;

use App\Entity\Deal;
use App\Service\Crm\DealStages;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsEntityListener;
use Doctrine\ORM\Events;

/** Gives each deal the chances of winning set for the stages of this install, for its weighted amount. */
#[AsEntityListener(event: Events::postLoad, entity: Deal::class)]
#[AsEntityListener(event: Events::prePersist, entity: Deal::class)]
final readonly class DealStageListener
{
    public function __construct(private DealStages $stages)
    {
    }

    public function postLoad(Deal $deal): void
    {
        $deal->setStageProbabilities($this->stages->probabilities());
    }

    public function prePersist(Deal $deal): void
    {
        $deal->setStageProbabilities($this->stages->probabilities());
    }
}
