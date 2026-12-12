<?php

declare(strict_types=1);

namespace App\Twig;

use App\Entity\Service;
use App\Entity\StickyFlash;
use App\Repository\ServiceRepository;
use App\Repository\StickyFlashRepository;
use Twig\Attribute\AsTwigFunction;

final readonly class LayoutExtension
{
    public function __construct(
        private StickyFlashRepository $flashes,
        private ServiceRepository $services,
    ) {
    }

    /** @return StickyFlash[] */
    #[AsTwigFunction('sticky_flashes')]
    public function activeFlashes(): array
    {
        return $this->flashes->findPublished();
    }

    /** @return Service[] */
    #[AsTwigFunction('footer_services')]
    public function footerServices(): array
    {
        return $this->services->findPublished(4);
    }
}
