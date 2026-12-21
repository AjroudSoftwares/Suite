<?php

declare(strict_types=1);

namespace App\Twig;

use App\Entity\AbstractProspect;
use App\Service\ClientOverview;
use Twig\Attribute\AsTwigFunction;

/** The overview and history on a client's or prospect's page (templates/backoffice/_client_overview.html.twig). */
final readonly class ClientOverviewExtension
{
    public function __construct(private ClientOverview $overview)
    {
    }

    /** @return array<string, mixed> */
    #[AsTwigFunction('backoffice_client_overview')]
    public function overview(AbstractProspect $record): array
    {
        return $this->overview->of($record);
    }
}
