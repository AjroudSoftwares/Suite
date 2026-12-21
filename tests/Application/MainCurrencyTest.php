<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Accounting\MainCurrency;
use App\Entity\Admin;
use App\Entity\BillingSettings;
use App\Entity\Deal;
use App\Entity\Expense;
use App\Entity\Product;
use App\Entity\PurchaseOrder;
use App\Entity\PurchaseOrderLine;
use App\Entity\Quote;
use App\Entity\Supplier;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/** Paramètres → Billing → main currency: what new documents start with and what the price list is in. */
class MainCurrencyTest extends WebTestCase
{
    private KernelBrowser $browser;
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        $this->browser = static::createClient();
        $this->browser->disableReboot();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
        $this->browser->loginUser($this->em->getRepository(Admin::class)->findOneBy(['username' => 'admin']));
    }

    public function testNewDocumentsAndThePriceListUseIt(): void
    {
        $form = $this->browser->request('GET', '/admin/settings/billing')->filter('#stamp-duty')->closest('form')?->form();
        $this->assertNotNull($form);
        $this->assertSame('TND', $form['currency']->getValue());
        $this->browser->submit($form, ['currency' => 'USD']);
        $this->assertResponseRedirects('/admin/settings/billing');
        $this->assertSame('USD', $this->em->getRepository(BillingSettings::class)->findOneBy([])?->getCurrency());

        foreach (['quote' => 'devise', 'invoice' => 'devise', 'deal' => 'currency', 'expense' => 'currency', 'purchase-order' => 'currency'] as $admin => $field) {
            $selected = $this->browser->request('GET', "/admin/$admin/new")->filter("select[name$=\"[$field]\"] option[selected]");
            $this->assertResponseIsSuccessful();
            $this->assertSame(['USD', 'USD ($)'], [$selected->attr('value'), $selected->text()], $admin);
        }

        // Saved without a currency (data API, imports, code), or with one.
        $this->em->persist($product = (new Product())->setName('Cable')->setUnitPrice(1234.5)->setPurchasePrice(800));
        $this->em->persist($supplier = (new Supplier())->setName('Parts'));
        $this->em->persist($deal = (new Deal())->setTitle('Site'));
        $this->em->persist($expense = (new Expense())->setSupplier($supplier)->setAmount(5)->setDate(new \DateTimeImmutable()));
        $this->em->persist($quote = (new Quote())->setAmount(5));
        $this->em->persist($abroad = (new Quote())->setAmount(5)->setDevise('eur'));
        $this->em->persist($order = (new PurchaseOrder())->setSupplier($supplier)->addLine((new PurchaseOrderLine())->setProduct($product)));
        $this->em->persist($foreign = (new PurchaseOrder())->setSupplier($supplier)->setCurrency('EUR')->addLine((new PurchaseOrderLine())->setProduct($product)));
        $this->em->flush();
        $this->assertSame(['USD', 'USD', 'USD', 'EUR'], [$deal->getCurrency(), $expense->getCurrency(), $quote->getDevise(), $abroad->getDevise()]);
        $this->assertSame([800.0, null], [$order->getLines()[0]->getUnitPrice(), $foreign->getLines()[0]->getUnitPrice()], 'a price in dollars is not copied to an order in euros');

        $this->browser->request('GET', '/admin/product?_locale=en');
        $this->assertSelectorTextContains('.admin-content, main', '$1,234.50');
    }

    public function testNeverChosenItIsTheOneMostDocumentsUse(): void
    {
        $main = static::getContainer()->get(MainCurrency::class);
        $this->assertSame('TND', $main->get());
        foreach (['EUR', 'EUR', 'USD'] as $currency) {
            $this->em->persist((new Quote())->setAmount(1)->setDevise($currency));
        }
        $this->em->flush();
        $main->reset();
        $this->assertSame('EUR', $main->get());
        $this->assertSame(['EUR' => 'EUR (€)', 'USD' => 'USD ($)'], \array_slice($main->choices(), 0, 2));
        $this->assertArrayNotHasKey('FRF', $main->choices(), 'francs are gone');
    }
}
