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
use Symfony\Component\Mime\Email;

class PurchaseOrderTest extends WebTestCase
{
    private const string CANCEL = 'Annuler (ou clore) la commande';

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
        $this->em->persist($supplier = (new Supplier())->setName('Parts Ltd')->setEmail('orders@parts.example')->setAddress('1 Dock Road'));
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
        $this->press($id, 'receive', 'Réceptionner'); // everything, as proposed
        $this->assertSame('received', $this->order($id)->getStatus());
        $this->assertSame(3.0, $this->em->find(Product::class, $router->getId())->getStock());
        $this->press($id, 'receive', 'Réceptionner');
        $this->press($id, 'cancel', self::CANCEL);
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

    public function testAPartialDeliveryLeavesTheRestExpected(): void
    {
        $this->em->persist($supplier = (new Supplier())->setName('Slow Ltd'));
        $this->em->persist($cable = (new Product())->setName('Cable')->setType('product')->setUnitPrice(5)->setPurchasePrice(2)->setStockTracked(true));
        $this->em->persist($order = (new PurchaseOrder())->setSupplier($supplier)->addLine($line = (new PurchaseOrderLine())->setProduct($cable)->setQuantity(10)));
        $this->em->flush();
        [$id, $field] = [(int) $order->getId(), 'received[' . $line->getId() . ']'];
        $stock = fn (): float => (float) $this->em->find(Product::class, $cable->getId())?->getStock();

        $this->press($id, 'receive', 'Réceptionner', [$field => '0']);
        $this->assertSame('draft', $this->order($id)->getStatus(), 'nothing arrived');
        $this->press($id, 'receive', 'Réceptionner', [$field => '4']);
        $this->assertSame('partial', $this->order($id)->getStatus());
        $this->assertSame([4.0, 6.0], [$stock(), $this->order($id)->getLines()[0]->getRemaining()]);
        $this->press($id, 'ordered', 'Marquer comme commandé');
        $this->assertSame('partial', $this->order($id)->getStatus());
        $this->press($id, 'receive', 'Réceptionner', [$field => '50']);
        $this->assertSame('received', $this->order($id)->getStatus());
        $this->assertSame(10.0, $stock(), 'never more than ordered');

        $supplier = $this->em->find(Supplier::class, $supplier->getId());
        $this->em->persist($second = (new PurchaseOrder())->setSupplier($supplier)->addLine($line = (new PurchaseOrderLine())->setDescription('Desk')->setQuantity(2)->setUnitPrice(90)));
        $this->em->flush();
        $id = (int) $second->getId();
        $this->press($id, 'receive', 'Réceptionner', ['received[' . $line->getId() . ']' => '1']);
        $this->press($id, 'cancel', self::CANCEL);
        $this->assertTrue($this->order($id)->isReceived(), 'closed: the rest is given up');
    }

    public function testSentToTheSupplierAsASignedLink(): void
    {
        $this->em->persist($supplier = (new Supplier())->setName('Parts Ltd')->setEmail('orders@parts.example'));
        $this->em->persist($order = (new PurchaseOrder())->setSupplier($supplier)->setCurrency('EUR')->addLine((new PurchaseOrderLine())->setDescription('Screen')->setQuantity(2)->setUnitPrice(150)));
        $this->em->flush();
        $id = (int) $order->getId();

        $crawler = $this->browser->request('GET', "/admin/purchase-order/action/send?id=$id");
        $this->assertSelectorTextContains('.admin-confirm', 'orders@parts.example');
        $this->browser->submit($crawler->selectButton('Envoyer au fournisseur')->form(['locale' => 'en']));
        $email = $this->getMailerMessage();
        $this->assertInstanceOf(Email::class, $email);
        $this->assertSame('Purchase order ' . $order->getReference(), $email->getSubject());
        $this->assertSame('orders@parts.example', $email->getTo()[0]->getAddress());
        $this->assertSame(1, preg_match('#href="(http://localhost/en/purchase-order/[^"]+)"#', (string) $email->getHtmlBody(), $match));
        $this->assertSame('ordered', $this->order($id)->getStatus());
        $this->assertNotNull($this->order($id)->getSentAt());

        $this->browser->restart();
        $this->browser->request('GET', html_entity_decode($match[1]));
        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('main', 'Screen');
        $this->assertSame('noindex', $this->browser->getResponse()->headers->get('X-Robots-Tag'));
        $this->browser->request('GET', "/en/purchase-order/$id");
        $this->assertResponseStatusCodeSame(403, 'only with the signature');
    }

    public function testAnOrderWithoutLinesIsNotReceived(): void
    {
        $this->em->persist($supplier = (new Supplier())->setName('Empty Ltd'));
        $this->em->persist($order = (new PurchaseOrder())->setSupplier($supplier));
        $this->em->flush();

        $this->press((int) $order->getId(), 'receive', 'Réceptionner');
        $this->assertSame('draft', $this->order((int) $order->getId())->getStatus());
    }

    /** @param array<string, string> $fields */
    private function press(int $id, string $action, string $button, array $fields = []): void
    {
        $crawler = $this->browser->request('GET', "/admin/purchase-order/action/$action?id=$id");
        $this->assertResponseIsSuccessful();
        $this->browser->submit($crawler->selectButton($button)->form($fields));
        $this->assertResponseRedirects();
    }

    private function order(int $id): PurchaseOrder
    {
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
        $this->em->clear();

        return $this->em->find(PurchaseOrder::class, $id);
    }
}
