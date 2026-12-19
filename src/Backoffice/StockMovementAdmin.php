<?php

declare(strict_types=1);

namespace App\Backoffice;

use AjroudSoftwares\AdminBundle\Attribute\AsAdmin;
use AjroudSoftwares\AdminBundle\Config\AdminConfig;
use AjroudSoftwares\AdminBundle\Field\Fields;
use AjroudSoftwares\AdminBundle\Resource\Admin;
use App\Entity\StockMovement;

/** Stock movements: goods in (positive) and out (negative); each one updates the product's stock. */
#[AsAdmin(StockMovement::class, label: 'admin.resource.stock_movement', singular: 'admin.resource.stock_movement_one', icon: 'bi:arrow-left-right', group: 'admin.group.stock', order: 47)]
final class StockMovementAdmin extends Admin
{
    public function fields(Fields $fields): void
    {
        $fields->date('date')->filterable();
        $fields->relation('product')->filterable();
        $fields->number('quantity');
        $fields->choice('reason', array_combine(StockMovement::REASONS, array_map(static fn (string $v): string => 'admin.stock_movement.reason_' . $v, StockMovement::REASONS)))->filterable();
        $fields->text('reference');
        $fields->textarea('notes')->hideOnIndex();
    }

    public function configure(AdminConfig $config): void
    {
        $config->importable();
        $config->defaultSort('date', 'DESC');
    }
}
