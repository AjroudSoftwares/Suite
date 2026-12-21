<?php

namespace App\Tests\Application;

use App\Entity\Admin;
use App\Entity\Expense;
use App\Entity\Supplier;
use App\Event\TickEvent;
use App\Storage\Storages;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;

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

    /** Receipts are business documents: never among the public images, and old ones are moved by the hourly tick. */
    public function testReceiptsArePrivate(): void
    {
        $client = static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $storages = static::getContainer()->get(Storages::class);
        $png = (string) base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==', true);
        $old = 'assets/media/expenses/test-receipt.png';
        $storages->media()->write($old, $png);
        $em->persist($supplier = (new Supplier())->setName('Taxi'));
        $em->persist($expense = (new Expense())->setSupplier($supplier)->setDate(new \DateTimeImmutable('2026-12-01'))->setAmount(12)->setReceipt($old));
        $em->flush();

        static::getContainer()->get(EventDispatcherInterface::class)->dispatch(new TickEvent(new \DateTimeImmutable()));
        $em->refresh($expense);
        $moved = (string) $expense->getReceipt();
        $this->assertStringStartsWith('receipts/', $moved);
        $this->assertFalse($storages->media()->fileExists($old));
        $url = '/admin/' . str_replace('.', '/', $moved); // no .png at the end: nginx would look for a file
        $client->request('GET', $url);
        $this->assertResponseStatusCodeSame(302, 'sent to the login page');

        $client->loginUser($em->getRepository(Admin::class)->findOneBy(['username' => 'admin']));
        $crawler = $client->request('GET', '/admin/expense/' . $expense->getId() . '/edit');
        $this->assertCount(1, $crawler->filter('img[src="' . $url . '"]'));
        $client->request('GET', $url);
        $this->assertResponseHeaderSame('Content-Type', 'image/png');
        $this->assertSame($png, $client->getInternalResponse()->getContent());

        // Replaced from the form: the new one is private too, the old file is gone.
        file_put_contents($path = (string) tempnam(sys_get_temp_dir(), 'rec'), $png);
        $form = $crawler->filter('input[type=file]')->closest('form')?->form();
        $this->assertNotNull($form);
        $form[$crawler->filter('input[type=file]')->attr('name')]->upload($path);
        $client->submit($form);
        $this->assertResponseRedirects();
        $new = (string) static::getContainer()->get(EntityManagerInterface::class)->find(Expense::class, $expense->getId())?->getReceipt();
        $this->assertMatchesRegularExpression('#^receipts/[0-9a-f]{32}\.png$#', $new);
        $files = static::getContainer()->get(Storages::class)->files();
        $this->assertFalse($files->fileExists($moved));
        $files->delete($new);
    }
}
