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
