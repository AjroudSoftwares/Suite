<?php

namespace App\Tests\Application;

use App\Entity\Admin;
use App\Entity\CreditNote;
use App\Entity\Deal;
use App\Entity\DocumentLine;
use App\Entity\Invoice;
use App\Entity\Payment;
use App\Entity\Product;
use App\Entity\Prospect;
use App\Entity\StockMovement;
use App\Entity\Task;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/** The ERP and CRM basics: payments and credit notes settle invoices, movements set stock, the pipeline and tasks, their admin pages and API. */
class ErpTest extends WebTestCase
{
    public function testPaymentsAndCreditNotesSettleTheInvoice(): void
    {
        static::bootKernel();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->persist($prospect = (new Prospect())->setUsername('Balance Co')->setEmail('balance@example.com'));
        $em->persist($invoice = (new Invoice())->setProspect($prospect)->setAmount(1000)->setTva(0.19));
        $em->flush();
        $id = $invoice->getId();

        $em->persist((new Payment())->setInvoice($invoice)->setDate(new \DateTimeImmutable())->setAmount(500));
        $em->flush();
        $em->clear();
        $invoice = $em->find(Invoice::class, $id);
        $this->assertFalse($invoice->isPaid(), 'a partial payment');
        $this->assertSame(690.0, $invoice->getBalance());

        $em->persist((new CreditNote())->setInvoice($invoice)->setReason('Discount')
            ->addLine((new DocumentLine())->setDescription('Commercial gesture')->setUnitPrice(100)));
        $em->persist($last = (new Payment())->setInvoice($invoice)->setDate(new \DateTimeImmutable())->setAmount(571));
        $em->flush();
        $em->clear();
        $invoice = $em->find(Invoice::class, $id);
        $this->assertTrue($invoice->isPaid(), 'payments + credit note cover 1190');
        $this->assertSame(0.0, $invoice->getBalance());
        $this->assertSame('AV', $invoice->getCreditNotes()->first()->getPrefix());
        $this->assertSame(1, $invoice->getCreditNotes()->first()->getNumber());

        $em->remove($em->find(Payment::class, $last->getId()));
        $em->flush();
        $em->clear();
        $this->assertFalse($em->find(Invoice::class, $id)->isPaid(), 'unpaid again once a payment is removed');
    }

    public function testStockPipelineAndTasks(): void
    {
        static::bootKernel();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->persist($product = (new Product())->setName('Router')->setType('product')->setUnitPrice(120)->setStockTracked(true)->setStockAlert(2));
        $em->persist((new StockMovement())->setProduct($product)->setDate(new \DateTimeImmutable())->setQuantity(10)->setReason('purchase'));
        $em->persist($sale = (new StockMovement())->setProduct($product)->setDate(new \DateTimeImmutable())->setQuantity(-9)->setReason('sale'));
        $em->flush();
        $this->assertSame(1.0, $product->getStock());
        $this->assertTrue($product->isLowStock());
        $sale->setQuantity(-4);
        $em->flush();
        $this->assertSame(6.0, $product->getStock());

        $deal = (new Deal())->setTitle('ERP rollout')->setAmount(10000)->setStage('proposal');
        $this->assertSame(5000.0, $deal->getWeightedAmount());
        $this->assertNull($deal->getClosedAt());
        $deal->setStage('won');
        $this->assertNotNull($deal->getClosedAt());
        $this->assertFalse($deal->isOpen());

        $task = (new Task())->setTitle('Call back')->setDueAt(new \DateTimeImmutable('-1 day'));
        $this->assertTrue($task->isOverdue());
        $task->setDone(true);
        $this->assertNotNull($task->getDoneAt());
        $this->assertFalse($task->isOverdue());
    }

    public function testAdminPagesAndDataApi(): void
    {
        $client = static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $client->loginUser($em->getRepository(Admin::class)->findOneBy(['username' => 'admin']));
        foreach (['supplier', 'product', 'stock-movement', 'payment', 'credit-note', 'deal', 'task', 'time-entry'] as $admin) {
            $client->request('GET', '/admin/' . $admin);
            $this->assertResponseIsSuccessful($admin);
            $client->request('GET', '/admin/' . $admin . '/new');
            $this->assertResponseIsSuccessful($admin . ' form');
        }

        $client->request('GET', '/api/content', server: ['HTTP_AUTHORIZATION' => 'Bearer test-token-0123456789abcdef0123456789abcdef']);
        $resources = json_decode((string) $client->getResponse()->getContent(), true)['resources'];
        foreach (['supplier', 'product', 'stock_movement', 'payment', 'credit_note', 'deal', 'task', 'time_entry'] as $name) {
            $this->assertArrayHasKey($name, $resources);
        }
        $this->assertSame(Deal::STAGES, $resources['deal']['fields']['stage']['choices']);
        $this->assertTrue($resources['product']['fields']['stock']['readonly']);
    }
}
