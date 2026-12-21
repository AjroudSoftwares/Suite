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
use App\Event\DocumentSendingEvent;
use App\Service\Purchases\PurchaseOrders;
use App\Service\Purchases\PurchaseOrderSender;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/** Purchase orders: numbered on creation (BC-0001…), printed for the supplier, received into the stock, then invoiced (expense). */
#[AsAdmin(PurchaseOrder::class, label: 'admin.resource.purchase_order', singular: 'admin.resource.purchase_order_one', icon: 'bi:cart', group: 'admin.group.purchases', order: 43)]
final class PurchaseOrderAdmin extends Admin
{
    use HasCurrencyField;

    public function __construct(private readonly PurchaseOrders $orders, private readonly SalesActions $actions, private readonly UrlGeneratorInterface $urls, private readonly PurchaseOrderSender $sender, private readonly EmailLocale $locale, private readonly RequestStack $requests, private readonly EventDispatcherInterface $dispatcher)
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
        $this->currencyField($fields, 'currency')->hideOnIndex();
        $fields->textarea('notes')->hideOnIndex()->help('admin.purchase_order.notes_help');
        $fields->children('lines');
        $fields->money('amount', currencyField: 'currency')->hideOnForm();
        $fields->money('total', currencyField: 'currency')->hideOnForm();
        $fields->dateTime('sentAt')->hideOnForm()->hideOnIndex();
        $fields->date('receivedAt')->hideOnForm()->hideOnIndex();
        $fields->relation('expense')->hideOnForm()->hideOnIndex();
    }

    public function configure(AdminConfig $config): void
    {
        $config->defaultSort('date', 'DESC');
    }

    #[AsAction(label: 'admin.action.print', icon: 'bi:printer', readOnly: true)]
    public function print(PurchaseOrder $order): ActionResult
    {
        return ActionResult::redirect($this->urls->generate('admin_purchase_order_print', ['id' => $order->getId()]));
    }

    #[AsAction(label: 'admin.purchase_order.send', icon: 'bi:send', confirm: true)]
    public function send(PurchaseOrder $order): ActionResult
    {
        if ($refused = $this->refusal($order)) {
            return $refused;
        }
        if ($order->getLines()->isEmpty()) {
            return ActionResult::error('admin.purchase_order.no_lines');
        }
        $email = (string) $order->getSupplier()?->getEmail();
        if ($email === '') {
            return ActionResult::error('admin.action.no_email');
        }

        return $this->sender->send($order, $this->locale->chosen())
            ? ActionResult::success('admin.action.sent', ['%reference%' => $order->getReference(), '%email%' => $email])
            : ActionResult::error('admin.action.not_sent');
    }

    /** For an order placed by phone or on the supplier's site. */
    #[AsAction(label: 'admin.purchase_order.mark_ordered', icon: 'bi:check2', confirm: true)]
    public function ordered(PurchaseOrder $order): ActionResult
    {
        if ($order->isReceived() || $order->hasReceipts()) {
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
        if ($refused = $this->refusal($order)) {
            return $refused;
        }
        $quantities = array_map(floatval(...), $this->requests->getCurrentRequest()?->request->all('received') ?? []);
        if (array_filter($quantities, static fn (float $quantity): bool => $quantity > 0) === []) {
            return ActionResult::error('admin.purchase_order.nothing_arrived');
        }
        $movements = $this->orders->receive($order, $quantities);

        return ActionResult::success($order->getStatus() === 'received' ? 'admin.purchase_order.received' : 'admin.purchase_order.received_part', ['%reference%' => $order->getReference(), '%count%' => (string) $movements]);
    }

    #[AsAction(label: 'admin.purchase_order.record_invoice', icon: 'bi:wallet2')]
    public function recordInvoice(PurchaseOrder $order): ActionResult
    {
        if ($refused = $this->refusal($order)) {
            return $refused;
        }
        $expense = $this->orders->recordInvoice($order);

        return $this->actions->openConverted($expense, (string) $expense->getId());
    }

    #[AsAction(label: 'admin.purchase_order.cancel', icon: 'bi:x-circle', confirm: true, style: 'danger')]
    public function cancel(PurchaseOrder $order): ActionResult
    {
        if ($order->isReceived()) {
            return ActionResult::error('admin.purchase_order.already_received');
        }
        $this->orders->cancel($order);

        return ActionResult::success($order->getStatus() === 'received' ? 'admin.purchase_order.closed' : 'admin.purchase_order.cancelled', ['%reference%' => $order->getReference()]);
    }

    /** A module may hold the order back, e.g. mcp while an AI's changes await review. */
    private function refusal(PurchaseOrder $order): ?ActionResult
    {
        $refusal = $this->dispatcher->dispatch(new DocumentSendingEvent($order))->refusal();

        return $refusal !== null ? ActionResult::error($refusal[0], $refusal[1]) : null;
    }
}
