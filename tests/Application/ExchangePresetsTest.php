<?php

namespace App\Tests\Application;

use AjroudSoftwares\AdminBundle\Export\ExportSettings;
use AjroudSoftwares\AdminBundle\Export\ProfileExporter;
use AjroudSoftwares\AdminBundle\Export\XlsxWriter;
use AjroudSoftwares\AdminBundle\Import\CsvImporter;
use AjroudSoftwares\AdminBundle\Import\ImportSettings;
use AjroudSoftwares\AdminBundle\Import\PresetDirectory;
use AjroudSoftwares\AdminBundle\Import\ProfileStore;
use AjroudSoftwares\AdminBundle\Import\ValueTransformer;
use AjroudSoftwares\AdminBundle\Resource\ResourceRegistry;
use App\Entity\Admin;
use App\Entity\Supplier;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/** The ready-made profiles in config/presets (Dolibarr, Invoice Ninja, Odoo, accountant) match the admins they target. */
class ExchangePresetsTest extends WebTestCase
{
    public function testEveryPresetMatchesItsAdmin(): void
    {
        $registry = static::getContainer()->get(ResourceRegistry::class);
        $importer = static::getContainer()->get(CsvImporter::class);
        $exporter = static::getContainer()->get(ProfileExporter::class);
        $presets = [...new PresetDirectory(static::getContainer()->getParameter('kernel.project_dir') . '/config/presets')->presets()];
        $this->assertCount(\count(glob(static::getContainer()->getParameter('kernel.project_dir') . '/config/presets/*.json') ?: []), $presets, 'every file is readable');

        foreach ($presets as $preset) {
            $resource = $registry->get($preset->admin);
            $where = $preset->admin . ' / ' . $preset->name;
            if ($preset->kind === ProfileStore::IMPORT) {
                $this->assertTrue($resource->config->isImportable(), $where);
                $settings = ImportSettings::fromArray($preset->settings);
                $this->assertSame([], $settings->ruleErrors(), $where);
                $this->assertSame([], array_diff(array_keys($settings->fields), array_keys($importer->fields($resource))), $where . ': fields of the import');
                $this->assertSame([], array_diff($settings->keys, array_keys($importer->keyFields($resource))), $where . ': key fields');
                foreach ($settings->fields as $name => $source) {
                    ValueTransformer::parse($source['rules']);
                    $this->assertTrue($source['column'] !== null || $source['value'] !== null, $where . ': ' . $name);
                }
            } else {
                $settings = ExportSettings::fromArray($preset->settings);
                $this->assertSame([], array_diff(array_column($settings->columns, 'path'), array_keys($exporter->columns($resource))), $where . ': columns');
                $this->assertArrayHasKey((string) $settings->period['field'], $exporter->dateFields($resource), $where . ': period');
                $this->assertSame(\count($preset->settings['columns']), \count($settings->columns), $where);
            }
        }
    }

    /** Each tool's own export is recognised by its columns, and only there. */
    public function testFilesAreRecognised(): void
    {
        $presets = static::getContainer()->get(\AjroudSoftwares\AdminBundle\Import\ProfilePresets::class);
        foreach ([
            ['client', 'Shopify: customers → clients', 'Customer ID,First Name,Last Name,Email,Accepts Email Marketing,Default Address Company,Default Address Address1,Default Address City,Default Address Zip,Default Address Phone,Phone,Note,Tags'],
            ['product', 'Shopify: products', 'Handle,Title,Body (HTML),Vendor,Type,Tags,Published,Variant SKU,Variant Price,Variant Taxable,Image Src,Cost per item'],
            ['product', 'WooCommerce: products', 'ID,Type,SKU,Name,Published,Short description,Description,Tax status,In stock?,Stock,Sale price,Regular price,Categories'],
            ['prospect', 'HubSpot: contacts → prospects', 'Record ID,First Name,Last Name,Email,Phone Number,Contact owner,Lead Status,Company Name,Original Traffic Source'],
            ['client', 'Salesforce: accounts → clients', 'Account Name,Type,Billing Street,Billing City,Billing Zip/Postal Code,Phone,Website,Account Source'],
            ['prospect', 'Google Contacts → prospects', 'First Name,Middle Name,Last Name,Organization Name,Notes,E-mail 1 - Label,E-mail 1 - Value,Phone 1 - Value,Address 1 - Formatted'],
            ['client', 'Odoo: contacts → clients', 'id,name,email,phone,street,zip,city,vat'],
            ['client', null, 'Nom,E-mail'],
        ] as [$admin, $name, $header]) {
            $this->assertSame($name, $presets->recognise($admin, explode(',', $header)), $header);
        }
    }

    public function testShopifyCustomersKeepWhatTheFileDoesNotSay(): void
    {
        $client = static::createClient();
        $client->disableReboot();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $client->loginUser($em->getRepository(Admin::class)->findOneBy(['username' => 'admin']));
        $em->persist($known = (new \App\Entity\Client())->setUsername('Ada')->setEmail('ada@example.com')->setPhone('+44 1')->setAddress('London'));
        $em->flush();
        $file = (string) tempnam(sys_get_temp_dir(), 'csv');
        file_put_contents($file, "First Name,Last Name,Email,Default Address Address1,Default Address City,Default Address Zip,Phone,Note\nAda,Lovelace,Ada@Example.com,,,,,\nAlan,Turing,alan@example.com,1 King St,Leeds,LS1,'+44 2,VIP\n");
        $form = $client->request('GET', '/admin/client/import')->filter('input[name="_step"][value="upload"]')->closest('form')->form();
        $form['file']->upload($file);
        $client->submit($form);
        unlink($file);
        $client->submit($client->getCrawler()->filter('.alert-info button[value="profile_load"]')->form());
        $client->submit($client->getCrawler()->filter('button[value="check"]')->form(), ['_step' => 'check']);
        $client->submit($client->getCrawler()->filter('button[value="import"]')->form(), ['_step' => 'import']);
        $this->assertResponseRedirects('/admin/client');
        $em->clear();
        $known = $em->getRepository(\App\Entity\Client::class)->findOneBy(['email' => 'ada@example.com']);
        $this->assertSame(['Ada Lovelace', '+44 1', 'London'], [$known?->getUsername(), $known?->getPhone(), $known?->getAddress()], 'empty cells left them alone');
        $new = $em->getRepository(\App\Entity\Client::class)->findOneBy(['email' => 'alan@example.com']);
        $this->assertSame(['+44 2', "1 King St\nLS1 Leeds", 'VIP'], [$new?->getPhone(), $new?->getAddress(), $new?->getDescription()]);
    }

    /** An Odoo export (technical column names) into suppliers: alternatives found, the address built from three columns. */
    public function testOdooVendors(): void
    {
        $client = static::createClient();
        $client->disableReboot();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $client->loginUser($em->getRepository(Admin::class)->findOneBy(['username' => 'admin']));
        $crawler = $client->request('GET', '/admin/supplier/import');
        $this->assertSelectorExists('select[name="profile"] optgroup option[value="Odoo: contacts → suppliers"]');

        $file = (string) tempnam(sys_get_temp_dir(), 'csv');
        file_put_contents($file, "id,name,email,phone,vat,street,zip,city\n__export__.res_partner_7,Topnet SA,Support@Topnet.tn,71 000 000,1234567A,Rue du Lac,1053,Tunis\n");
        $form = $crawler->filter('input[name="_step"][value="upload"]')->closest('form')->form();
        $form['file']->upload($file);
        $form['profile']->select('Odoo: contacts → suppliers');
        $client->submit($form);
        unlink($file);
        $client->submit($client->getCrawler()->filter('button[value="check"]')->form(), ['_step' => 'check']);
        $client->submit($client->getCrawler()->filter('button[value="import"]')->form(), ['_step' => 'import']);
        $this->assertResponseRedirects('/admin/supplier');

        $supplier = $em->getRepository(Supplier::class)->findOneBy(['name' => 'Topnet SA']);
        $this->assertNotNull($supplier);
        $this->assertSame('support@topnet.tn', $supplier->getEmail());
        $this->assertSame('1234567A', $supplier->getTaxId());
        $this->assertSame("Rue du Lac\n1053 Tunis", $supplier->getAddress());

        $client->request('GET', '/admin/expense/export/custom');
        $this->assertSelectorExists('select[name="profile"] optgroup option[value="Accountant: purchases journal"]');
        $client->request('GET', '/admin/expense/export/custom?' . http_build_query(['profile' => 'Accountant: purchases journal', 'download' => 1]));
        $this->assertResponseHeaderSame('Content-Type', XlsxWriter::MIME_TYPE);
    }
}
