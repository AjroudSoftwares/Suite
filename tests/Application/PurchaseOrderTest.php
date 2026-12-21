<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Entity\Admin;
use App\Entity\Expense;
use App\Entity\Product;
use App\Entity\PurchaseOrder;
use App\Entity\PurchaseOrderLine;
use App\Entity\StockMovement;
use App\Entity\Supplier;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

class PurchaseOrderTest extends WebTestCase
{
    private KernelBrowser $browser;
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        $this->browser = static::createClient();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
        $this->browser->loginUser($this->em->getRepository(Admin::class)->findOneBy(['username' => 'admin']));
    }

    public function testFromTheOrderToTheStockAndTheExpense(): void
    {
        $this->em->persist($supplier = (new Supplier())->setName('Parts Ltd')->setAddress('1 Dock Road'));
        $this->em->persist($router = (new Product())->setName('Router')->setType('product')->setUnit('pc')->setUnitPrice(320)->setPurchasePrice(210)->setStockTracked(true));
        $this->em->persist($order = (new PurchaseOrder())->setSupplier($supplier)->setTva(0.19)->setNotes('Deliver before noon')
            ->addLine((new PurchaseOrderLine())->setProduct($router)->setQuantity(3))
            ->addLine((new PurchaseOrderLine())->setDescription('Shipping')->setUnitPrice(20)));
        $this->em->persist($next = (new PurchaseOrder())->setSupplier($supplier));
        $this->em->flush();
        $id = (int) $order->getId();
        $this->assertSame($order->getNumber() + 1, $next->getNumber(), 'saved together');
        $this->assertSame(['Router', 'pc', 210.0], [$order->getLines()[0]->getDescription(), $order->getLines()[0]->getUnit(), $order->getLines()[0]->getUnitPrice()]);
        $this->assertSame([650.0, 123.5, 773.5], [$order->getAmount(), $order->getTaxAmount(), $order->getTotal()]);

        $this->browser->request('GET', '/admin/purchase-order');
        $this->assertResponseIsSuccessful();
        $this->browser->request('GET', "/admin/purchase-order/$id");
        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('body', 'Shipping');
        $this->browser->request('GET', "/admin/purchase-orders/$id/print");
        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('main', $order->getReference());
        $this->assertSelectorTextContains('main', 'Deliver before noon');

        $this->press($id, 'ordered', 'Marquer comme commandé');
        $this->assertSame('ordered', $this->order($id)->getStatus());
        $this->press($id, 'receive', 'Réceptionner');
        $this->assertSame('received', $this->order($id)->getStatus());
        $this->assertSame(3.0, $this->em->find(Product::class, $router->getId())->getStock());
        $this->press($id, 'receive', 'Réceptionner');
        $this->press($id, 'cancel', 'Annuler la commande');
        $this->assertSame('received', $this->order($id)->getStatus());
        $this->assertSame(1, $this->em->getRepository(StockMovement::class)->count(['reference' => $order->getReference()]), 'received once');

        $this->browser->request('GET', "/admin/purchase-order/$id");
        $this->browser->submit($this->browser->getCrawler()->selectButton('Enregistrer la facture du fournisseur')->form());
        $expense = $this->order($id)->getExpense();
        $this->assertNotNull($expense);
        $this->assertResponseRedirects('/admin/expense/' . $expense->getId() . '/edit');
        $this->assertSame([650.0, 0.19, 'Parts Ltd'], [$expense->getAmount(), $expense->getTva(), $expense->getSupplier()?->getName()]);

        $this->em->remove($expense);
        $this->em->flush();
        $this->assertNull($this->order($id)->getExpense(), 'deleting the expense lets it be recorded again');
        $this->assertSame(0, $this->em->getRepository(Expense::class)->count(['supplier' => $supplier->getId()]));
    }

    public function testAnOrderWithoutLinesIsNotReceived(): void
    {
        $this->em->persist($supplier = (new Supplier())->setName('Empty Ltd'));
        $this->em->persist($order = (new PurchaseOrder())->setSupplier($supplier));
        $this->em->flush();

        $this->press((int) $order->getId(), 'receive', 'Réceptionner');
        $this->assertSame('draft', $this->order((int) $order->getId())->getStatus());
    }

    private function press(int $id, string $action, string $button): void
    {
        $crawler = $this->browser->request('GET', "/admin/purchase-order/action/$action?id=$id");
        $this->assertResponseIsSuccessful();
        $this->browser->submit($crawler->selectButton($button)->form());
        $this->assertResponseRedirects();
    }

    private function order(int $id): PurchaseOrder
    {
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
        $this->em->clear();

        return $this->em->find(PurchaseOrder::class, $id);
    }
}
