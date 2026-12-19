<?php

namespace App\Tests\Application;

use App\Entity\Admin;
use App\Entity\Expense;
use App\Entity\Supplier;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/** Expenses (supplier invoices, receipts): an admin with a menu entry, and a data API resource agents can fill from scans. */
class ExpenseTest extends WebTestCase
{
    public function testAdminAndDataApi(): void
    {
        $client = static::createClient();
        $client->disableReboot();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->persist($supplier = (new Supplier())->setName('Cloud Host'));
        $em->persist($expense = (new Expense())->setSupplier($supplier)->setReference('INV-2026-12')->setCategory('hosting')
            ->setDate(new \DateTimeImmutable('2026-12-01'))->setAmount(100)->setTva(0.19)->setCurrency('eur'));
        $em->flush();
        $this->assertSame(119.0, $expense->getTotal());
        $this->assertSame('EUR', $expense->getCurrency());

        $client->loginUser($em->getRepository(Admin::class)->findOneBy(['username' => 'admin']));
        $client->request('GET', '/admin/expense');
        $this->assertResponseIsSuccessful();
        $this->assertAnySelectorTextContains('td', 'Cloud Host');
        $this->assertSelectorExists('.admin-sidebar a[href^="/admin/expense"]');
        $client->request('GET', '/admin/expense/' . $expense->getId());
        $this->assertResponseIsSuccessful();
        $client->request('GET', '/admin/expense/new');
        $this->assertResponseIsSuccessful();

        $client->request('GET', '/api/content', server: ['HTTP_AUTHORIZATION' => 'Bearer test-token-0123456789abcdef0123456789abcdef']);
        $resources = json_decode((string) $client->getResponse()->getContent(), true)['resources'];
        $this->assertSame(['supplier', 'date', 'amount'], $resources['expense']['required']);
    }
}
