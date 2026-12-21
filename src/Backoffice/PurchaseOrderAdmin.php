<?php

declare(strict_types=1);

namespace App\Backoffice;

use AjroudSoftwares\AdminBundle\Action\ActionResult;
use AjroudSoftwares\AdminBundle\Attribute\AsAction;
use AjroudSoftwares\AdminBundle\Attribute\AsAdmin;
use AjroudSoftwares\AdminBundle\Config\AdminConfig;
use AjroudSoftwares\AdminBundle\Field\Fields;
use AjroudSoftwares\AdminBundle\Resource\Admin;
use App\Entity\PurchaseOrder;
use App\Service\Purchases\PurchaseOrders;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/** Purchase orders: numbered on creation (BC-0001…), printed for the supplier, received into the stock, then invoiced (expense). */
#[AsAdmin(PurchaseOrder::class, label: 'admin.resource.purchase_order', singular: 'admin.resource.purchase_order_one', icon: 'bi:cart', group: 'admin.group.purchases', order: 43)]
final class PurchaseOrderAdmin extends Admin
{
    public function __construct(private readonly PurchaseOrders $orders, private readonly SalesActions $actions, private readonly UrlGeneratorInterface $urls)
    {
    }

    public function fields(Fields $fields): void
    {
        $fields->text('reference')->hideOnForm();
        $fields->relation('supplier')->filterable();
        $fields->choice('status', array_combine(PurchaseOrder::STATUSES, array_map(static fn (string $s): string => 'admin.purchase_order.status_' . $s, PurchaseOrder::STATUSES)))->filterable()->hideOnForm();
        $fields->date('date')->filterable();
        $fields->date('expectedDate');
        $fields->percent('tva')->hideOnIndex();
        $fields->text('currency')->hideOnIndex();
        $fields->textarea('notes')->hideOnIndex()->help('admin.purchase_order.notes_help');
        $fields->children('lines');
        $fields->money('amount', currencyField: 'currency')->hideOnForm();
        $fields->money('total', currencyField: 'currency')->hideOnForm();
        $fields->date('receivedAt')->hideOnForm()->hideOnIndex();
        $fields->relation('expense')->hideOnForm()->hideOnIndex();
    }

    public function configure(AdminConfig $config): void
    {
        $config->defaultSort('date', 'DESC');
    }

    #[AsAction(label: 'admin.action.print', icon: 'bi:printer')]
    public function print(PurchaseOrder $order): ActionResult
    {
        return ActionResult::redirect($this->urls->generate('admin_purchase_order_print', ['id' => $order->getId()]));
    }

    #[AsAction(label: 'admin.purchase_order.mark_ordered', icon: 'bi:send', confirm: true)]
    public function ordered(PurchaseOrder $order): ActionResult
    {
        if ($order->isReceived()) {
            return ActionResult::error('admin.purchase_order.already_received');
        }
        $order->setStatus('ordered');

        return ActionResult::success('admin.purchase_order.ordered', ['%reference%' => $order->getReference()]);
    }

    #[AsAction(label: 'admin.purchase_order.receive', icon: 'bi:box-seam', confirm: true, style: 'primary')]
    public function receive(PurchaseOrder $order): ActionResult
    {
        if ($order->isReceived()) {
            return ActionResult::error('admin.purchase_order.already_received');
        }
        if ($order->getLines()->isEmpty()) {
            return ActionResult::error('admin.purchase_order.no_lines');
        }

        return ActionResult::success('admin.purchase_order.received', ['%reference%' => $order->getReference(), '%count%' => (string) $this->orders->receive($order)]);
    }

    #[AsAction(label: 'admin.purchase_order.record_invoice', icon: 'bi:wallet2')]
    public function recordInvoice(PurchaseOrder $order): ActionResult
    {
        $expense = $this->orders->recordInvoice($order);

        return $this->actions->openConverted($expense, (string) $expense->getId());
    }

    #[AsAction(label: 'admin.purchase_order.cancel', icon: 'bi:x-circle', confirm: true, style: 'danger')]
    public function cancel(PurchaseOrder $order): ActionResult
    {
        if ($order->isReceived()) {
            return ActionResult::error('admin.purchase_order.already_received');
        }
        $order->setStatus('cancelled');

        return ActionResult::success('admin.purchase_order.cancelled', ['%reference%' => $order->getReference()]);
    }
}
