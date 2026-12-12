<?php

declare(strict_types=1);

namespace App\Backoffice;

use AjroudSoftwares\AdminBundle\Action\ActionResult;
use AjroudSoftwares\AdminBundle\Config\Action;
use AjroudSoftwares\AdminBundle\Resource\ResourceRegistry;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Shared by the sales admins: after converting a record (request → prospect → client, quote → invoice), open the
 * new record's edit page in its own admin.
 */
final readonly class SalesActions
{
    public function __construct(
        private ResourceRegistry $registry,
        private UrlGeneratorInterface $urls,
    ) {
    }

    public function openConverted(object $record, string $id): ActionResult
    {
        $metadata = $this->registry->forEntity($record);
        $url = $metadata !== null ? $this->urls->generate($metadata->routeName(Action::Edit), ['id' => $id]) : $this->urls->generate('ajroud_admin_dashboard');

        return ActionResult::redirect($url, 'admin.action.converted');
    }
}
