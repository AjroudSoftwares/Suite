<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Entity\Admin;
use App\Entity\Client;
use App\Entity\CustomField;
use App\Entity\Product;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/** Custom fields: defined in Paramètres, edited in the record's form, shown in its list, in the data API, gone with their definition. */
class CustomFieldsTest extends WebTestCase
{
    private const TOKEN = 'test-token-0123456789abcdef0123456789abcdef';

    public function testDefinedEditedListedAndDeleted(): void
    {
        $browser = static::createClient();
        $browser->disableReboot();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->persist($client = (new Client())->setUsername('Olive Labs'));
        $em->flush();
        $admin = $em->getRepository(Admin::class)->findOneBy(['username' => 'admin']);
        \assert($admin instanceof Admin);
        $browser->loginUser($admin);

        // Two fields on clients and prospects, from Paramètres → Custom fields.
        foreach ([['Sector', 'sector', 'choice', "Retail\nHotels\nIndustry", true], ['Next visit', 'next_visit', 'date', '', false]] as [$label, $name, $type, $choices, $inList]) {
            $crawler = $browser->request('GET', '/admin/custom-field/new');
            $this->assertResponseIsSuccessful();
            $form = $crawler->filter('main form')->form();
            $form['entity[resource]'] = 'prospect';
            $form['entity[label]'] = $label;
            $form['entity[name]'] = $name;
            $form['entity[type]'] = $type;
            $form['entity[choices]'] = $choices;
            if ($inList) {
                $form['entity[inList]']->tick();
            }
            $browser->submit($form);
            $this->assertResponseRedirects();
        }
        $this->assertCount(2, $em->getRepository(CustomField::class)->findBy(['resource' => 'prospect']));

        // A choice field without choices is refused.
        $crawler = $browser->request('GET', '/admin/custom-field/new');
        $form = $crawler->filter('main form')->form();
        $form['entity[resource]'] = 'product';
        $form['entity[label]'] = 'Range';
        $form['entity[name]'] = 'range';
        $form['entity[type]'] = 'choice';
        $browser->submit($form);
        $this->assertResponseStatusCodeSame(422);

        // The client's form has both; the values land in custom_fields.
        $crawler = $browser->request('GET', '/admin/client/' . $client->getId() . '/edit');
        $this->assertResponseIsSuccessful();
        $form = $crawler->filter('main form')->form();
        $form['entity[custom_sector]'] = 'Hotels';
        $form['entity[custom_next_visit]'] = '2027-01-15';
        $browser->submit($form);
        $this->assertResponseRedirects();
        $em->clear();
        $client = $em->find(Client::class, $client->getId());
        \assert($client instanceof Client);
        $this->assertSame(['next_visit' => '2027-01-15', 'sector' => 'Hotels'], $client->getCustomFields());

        // The list shows the field marked "in the list", the detail page both.
        $browser->request('GET', '/admin/client');
        $this->assertSelectorTextContains('main table', 'Sector');
        $this->assertSelectorTextContains('main table', 'Hotels');
        $browser->request('GET', '/admin/client/' . $client->getId());
        $this->assertSelectorTextContains('main', 'Next visit');

        // Products have no custom field: their form is unchanged.
        $em->persist($product = (new Product())->setName('Router')->setUnitPrice(10));
        $em->flush();
        $crawler = $browser->request('GET', '/admin/product/' . $product->getId() . '/edit');
        $this->assertCount(0, $crawler->filter('[name^="entity[custom_"]'));

        // Deleting a definition deletes its values.
        $sector = $em->getRepository(CustomField::class)->findOneBy(['name' => 'sector']);
        \assert($sector instanceof CustomField);
        $em->remove($sector);
        $em->flush();
        $em->clear();
        $client = $em->find(Client::class, $client->getId());
        \assert($client instanceof Client);
        $this->assertSame(['next_visit' => '2027-01-15'], $client->getCustomFields());
    }

    public function testDataApi(): void
    {
        $browser = static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->persist((new CustomField())->setResource('product')->setName('warranty')->setLabel('Warranty (months)')->setType('number'));
        $em->persist($product = (new Product())->setName('Router')->setUnitPrice(10)->setCustomFields(['warranty' => 24]));
        $em->flush();
        $call = static function (string $method, string $uri, ?array $body = null) use ($browser): ?array {
            $browser->request($method, $uri, server: ['HTTP_AUTHORIZATION' => 'Bearer ' . self::TOKEN, 'CONTENT_TYPE' => 'application/json'], content: $body === null ? null : json_encode($body));

            return json_decode((string) $browser->getResponse()->getContent(), true);
        };

        // The resource describes the fields, the record shows its values.
        $index = $call('GET', '/api/content') ?? [];
        $this->assertSame(['warranty' => ['label' => 'Warranty (months)', 'type' => 'number']], $index['resources']['product']['fields']['customFields']['keys'] ?? null);
        $this->assertArrayHasKey('custom_field', $index['resources']);
        $this->assertSame(['warranty' => 24], $call('GET', '/api/content/product/' . $product->getId())['customFields'] ?? null);

        if (!$index['writable']) {
            return; // Community edition: read-only API
        }
        $refused = $call('PATCH', '/api/content/product/' . $product->getId(), ['customFields' => ['warranty' => 'two years', 'color' => 'red']]);
        $this->assertResponseStatusCodeSame(422);
        $this->assertStringContainsString('"warranty" must be a number', implode(' ', $refused['details'] ?? []));
        $this->assertStringContainsString('"color" is not a custom field', implode(' ', $refused['details'] ?? []));
        $this->assertSame(['warranty' => 36], $call('PATCH', '/api/content/product/' . $product->getId(), ['customFields' => ['warranty' => 36]])['customFields'] ?? null);
    }
}
