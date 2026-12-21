<?php

declare(strict_types=1);

namespace App\EventListener;

use App\Entity\CreditNote;
use App\Entity\Invoice;
use App\Entity\Payment;
use App\Entity\Product;
use App\Entity\StockMovement;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\Events;
use Doctrine\ORM\UnitOfWork;

/**
 * Keeps two derived values right whatever saves the records (admin, data API, AI agents): an invoice is paid once
 * its payments and credit notes cover its total (and unpaid again if one is removed), and a tracked product's stock
 * is the sum of its movements. Only invoices and products whose payments, credit notes or movements change are
 * looked at.
 */
#[AsDoctrineListener(event: Events::onFlush, priority: -10)] // after DocumentTotalsListener: credit note totals come from their lines
final class BalancesListener
{
    public function onFlush(OnFlushEventArgs $args): void
    {
        $em = $args->getObjectManager();
        $uow = $em->getUnitOfWork();
        /** @var array<int, Invoice> $invoices */
        $invoices = [];
        /** @var array<int, Product> $products */
        $products = [];
        $changed = [...$uow->getScheduledEntityInsertions(), ...$uow->getScheduledEntityUpdates(), ...$uow->getScheduledEntityDeletions()];
        foreach ($changed as $entity) {
            $owners = match (true) {
                $entity instanceof Payment, $entity instanceof CreditNote => [$entity->getInvoice(), $this->original($uow, $entity, 'invoice')],
                $entity instanceof StockMovement => [$entity->getProduct(), $this->original($uow, $entity, 'product')],
                default => [],
            };
            foreach ($owners as $owner) {
                match (true) {
                    $owner instanceof Invoice => $invoices[spl_object_id($owner)] = $owner,
                    $owner instanceof Product => $products[spl_object_id($owner)] = $owner,
                    default => null,
                };
            }
        }

        foreach ($invoices as $invoice) {
            if ($uow->isScheduledForDelete($invoice)) {
                continue;
            }
            $credited = array_sum(array_map(static fn (CreditNote $c): float => $c->getTotal(), $this->members($em, CreditNote::class, 'invoice', $invoice)));
            $settled = $credited + array_sum(array_map(static fn (Payment $p): float => $p->getAmount(), $this->members($em, Payment::class, 'invoice', $invoice)));
            $paid = $settled > 0 && $settled >= $invoice->getDue($credited) - 0.005;
            if ($invoice->isPaid() !== $paid) {
                $invoice->setPaid($paid);
                $this->recompute($em, $invoice);
            }
        }
        foreach ($products as $product) {
            if ($uow->isScheduledForDelete($product)) {
                continue;
            }
            $stock = round(array_sum(array_map(static fn (StockMovement $m): float => $m->getQuantity(), $this->members($em, StockMovement::class, 'product', $product))), 3);
            if ($product->getStock() !== $stock) {
                $product->setStock($stock);
                $this->recompute($em, $product);
            }
        }
    }

    /**
     * The records pointing to $owner once this flush is done: those saved (current values, so a record moved to
     * another owner is left out), plus the new ones, minus the deleted ones.
     *
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return list<T>
     */
    private function members(EntityManagerInterface $em, string $class, string $field, object $owner): array
    {
        $uow = $em->getUnitOfWork();
        $found = [];
        $saved = $uow->isScheduledForInsert($owner) ? [] : $em->getRepository($class)->findBy([$field => $owner]);
        foreach ([...$saved, ...$uow->getScheduledEntityInsertions()] as $record) {
            if ($record instanceof $class && !$uow->isScheduledForDelete($record) && $this->value($record, $field) === $owner) {
                $found[spl_object_id($record)] = $record;
            }
        }

        return array_values($found);
    }

    private function value(object $record, string $field): mixed
    {
        return match (true) {
            $record instanceof Payment, $record instanceof CreditNote => $record->getInvoice(),
            $record instanceof StockMovement => $record->getProduct(),
            default => null,
        };
    }

    /** The owner before this flush, when the record was moved from one to another. */
    private function original(UnitOfWork $uow, object $entity, string $field): mixed
    {
        return $uow->getOriginalEntityData($entity)[$field] ?? null;
    }

    private function recompute(EntityManagerInterface $em, object $entity): void
    {
        $em->getUnitOfWork()->recomputeSingleEntityChangeSet($em->getClassMetadata($entity::class), $entity);
    }
}
