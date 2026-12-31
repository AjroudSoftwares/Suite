<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Tests\Functional;

use AjroudSoftwares\AdminBundle\Export\XlsxWriter;
use AjroudSoftwares\AdminBundle\Import\ImportRunner;
use AjroudSoftwares\AdminBundle\Import\ImportSettings;
use AjroudSoftwares\AdminBundle\Resource\ResourceRegistry;
use AjroudSoftwares\AdminBundle\Tests\App\DemoData;
use App\Entity\Article;
use App\Entity\ArticleStatus;
use App\Entity\Category;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/** CSV import (AdminConfig::importable()): upload, guessed mapping, check without saving, import of the valid lines. */
final class ImportTest extends WebTestCase
{
    private KernelBrowser $browser;

    protected function setUp(): void
    {
        $this->browser = static::createClient([], ['PHP_AUTH_USER' => 'admin', 'PHP_AUTH_PW' => 'admin']);
        DemoData::load($this->em());
    }

    public function testUploadMapCheckAndImport(): void
    {
        $crawler = $this->browser->request('GET', '/admin/article');
        $this->assertSelectorExists('a[href="/admin/article/import"]');
        $this->browser->request('GET', '/admin/category');
        $this->assertSelectorNotExists('a[href="/admin/category/import"]', 'not importable');
        $this->browser->request('GET', '/admin/category/import');
        $this->assertResponseStatusCodeSame(404);

        $this->browser->request('GET', '/admin/article/import?template=csv');
        $this->assertStringContainsString('Title', (string) $this->browser->getResponse()->getContent());

        $file = (string) tempnam(sys_get_temp_dir(), 'csv');
        file_put_contents($file, "\u{FEFF}Title;Status;Featured;Category;Price;Notes\n"
            . "Imported one;published;oui;Guides;\"1 234,50\";x\n"
            . ";draft;no;News;;missing title\n"
            . "Imported two;Draft;0;Nowhere;;unknown category\n"
            . "Imported three;draft;;;12;\n");
        $crawler = $this->browser->request('GET', '/admin/article/import');
        $form = $crawler->selectButton('Read the file')->form();
        $form['file']->upload($file);
        $this->browser->submit($form);
        $this->assertResponseIsSuccessful();
        $this->assertSelectorExists('select[name="settings[fields][title][column]"] option[value="Title"][selected]', 'guessed from the label');
        $this->assertSelectorExists('select[name="settings[fields][price][column]"] option[value="Price"][selected]');
        $this->assertSelectorNotExists('select option[value="Notes"][selected]', 'unknown column ignored');
        $this->assertSelectorExists('button[value="import"][disabled]', 'check first');

        $this->browser->submit($this->browser->getCrawler()->selectButton('Check every line')->form());
        $this->assertSelectorTextContains('.alert', '2 lines can be imported, 2 have problems');
        $this->assertAnySelectorTextContains('td', 'Title');
        $this->assertAnySelectorTextContains('td', 'Nowhere');
        $this->assertSame(0, $this->em()->getRepository(Article::class)->count(['title' => 'Imported one']), 'the check saves nothing');

        $this->browser->submit($this->browser->getCrawler()->selectButton('Import 2 valid lines')->form());
        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('.alert', '2 records created, 0 updated, 2 lines skipped.');
        $one = $this->em()->getRepository(Article::class)->findOneBy(['title' => 'Imported one']);
        $this->assertNotNull($one);
        $this->assertSame(ArticleStatus::Published, $one->getStatus());
        $this->assertTrue($one->isFeatured());
        $this->assertSame('Guides', $one->getCategory()?->getName());
        $this->assertNotNull($one->getPublishedAt(), 'the admin\'s beforeSave() ran');
        $this->assertNotNull($this->em()->getRepository(Article::class)->findOneBy(['title' => 'Imported three']));

        $this->browser->submit($this->browser->getCrawler()->selectButton('Download these lines')->form());
        $rejected = (string) $this->browser->getInternalResponse()->getContent();
        $this->assertStringContainsString('Title;Status;Featured;Category;Price;Notes;Problem', $rejected);
        $this->assertStringContainsString('"Imported two";Draft;0;Nowhere;;"unknown category";', $rejected);
        $this->assertStringNotContainsString('Imported one', $rejected, 'only the rejected lines');
        unlink($file);
    }

    /** Update by a key field, transformation rules, a fixed value, and related records created on the fly. */
    /** Parts of a large table for background imports: flat rows in order, documents never split, lines keep their number. */
    public function testChunks(): void
    {
        $runner = static::getContainer()->get(ImportRunner::class);
        $registry = static::getContainer()->get(ResourceRegistry::class);
        $flat = $runner->chunks($registry->get('article'), ['Title'], [['a'], ['b'], ['c']], ImportSettings::fromArray([]), 2);
        $this->assertSame([[0 => ['a'], 1 => ['b']], [2 => ['c']]], $flat);

        $header = ['Category', 'Article'];
        $rows = [['News', 'a'], ['', 'b'], ['Tips', 'c'], ['News', 'd'], ['Misc', 'e']];
        $settings = ImportSettings::fromArray(['lines' => ['field' => 'articles', 'group' => 'Category', 'fields' => ['title' => ['column' => 'Article']]]]);
        $parts = $runner->chunks($registry->get('category'), $header, $rows, $settings, 2);
        $this->assertSame([[0, 1, 3], [2, 4]], array_map(array_keys(...), $parts), 'News whole (3 rows) in the first part, by row position');
    }

    /** An empty cell does not empty a value unless asked; without a profile, a preset the file fits is proposed. */
    public function testEmptyCellsAndTheSuggestedPreset(): void
    {
        $this->em()->getRepository(Article::class)->findOneBy(['title' => 'Article 01'])?->setPrice(42);
        $this->em()->flush();
        $token = $this->upload("post_title;post_status;category;Price\nArticle 01;publish;;\n");
        $this->assertSelectorTextContains('.alert-info', 'This file looks like: WordPress posts.');
        $this->assertSelectorExists('#import-keep-filled[checked]', 'on for a file mapped by hand');
        $this->browser->submit($this->browser->getCrawler()->selectButton('Use this profile')->form());
        $this->assertSelectorExists('select[name="settings[fields][title][column]"] option[value="post_title"][selected]');
        $this->assertSelectorNotExists('.alert-info');

        $settings = ['fields' => ['title' => ['column' => 'post_title'], 'price' => ['column' => 'Price']], 'mode' => 'update', 'keys' => ['title']];
        $price = fn (): ?float => $this->em()->getRepository(Article::class)->findOneBy(['title' => 'Article 01'])?->getPrice();
        $this->browser->request('POST', '/admin/article/import', ['_token' => $token, '_step' => 'import', 'settings' => $settings + ['keepFilled' => '1']]);
        $this->assertEquals(42, $price());
        $token = $this->upload("post_title;Price\nArticle 01;\n");
        $this->browser->request('POST', '/admin/article/import', ['_token' => $token, '_step' => 'import', 'settings' => $settings]);
        $this->assertNull($price(), 'emptied when the option is off');
        $this->upload("Title;Status\nA;draft\n");
        $this->assertSelectorNotExists('.alert-info', 'nothing special about this file');
    }

    /** A caller that knows which record a row is (an id in another system) decides before the key fields. */
    public function testRowsMatchedByTheCaller(): void
    {
        $runner = static::getContainer()->get(ImportRunner::class);
        $resource = static::getContainer()->get(ResourceRegistry::class)->get('article');
        $article = $this->em()->getRepository(Article::class)->findOneBy(['title' => 'Article 01']);
        $this->assertNotNull($article);
        $settings = ImportSettings::fromArray(['fields' => ['title' => ['column' => 'T'], 'price' => ['column' => 'P'], 'status' => ['value' => 'draft']], 'mode' => 'upsert', 'keys' => ['title']]);
        $rows = [['Renamed elsewhere', '7'], ['Article 02', '8'], ['New', '9']];
        $result = $runner->run($resource, ['T', 'P'], $rows, $settings, true, static fn (int $row): ?object => $row === 0 ? $article : null);
        $this->assertSame([1, 2], [$result['created'], $result['updated']], 'one by the caller, one by its title');
        $this->assertSame([0, 1, 2], array_keys($result['records']));
        $this->assertSame((string) $article->getId(), $result['records'][0]);
        $this->assertSame('Renamed elsewhere', $article->getTitle());
    }

    public function testExcelFile(): void
    {
        $this->browser->request('GET', '/admin/article/import?template=xlsx');
        $this->assertResponseHeaderSame('Content-Type', XlsxWriter::MIME_TYPE . '; charset=UTF-8');

        $file = (string) tempnam(sys_get_temp_dir(), 'xlsx');
        file_put_contents($file, XlsxWriter::write([['Title', 'Status', 'Category'], ['From Excel', 'draft', 'Guides'], ['', 'draft', 'Nowhere']], header: true));
        $form = $this->browser->request('GET', '/admin/article/import')->selectButton('Read the file')->form();
        $form['file']->upload($file);
        $this->browser->submit($form);
        $this->assertSelectorExists('select[name="settings[fields][title][column]"] option[value="Title"][selected]', 'an Excel file, read by its content');
        $this->browser->submit($this->browser->getCrawler()->selectButton('Check every line')->form());
        $this->browser->submit($this->browser->getCrawler()->selectButton('Import 1 valid lines')->form());
        $this->assertNotNull($this->em()->getRepository(Article::class)->findOneBy(['title' => 'From Excel']));

        $this->browser->submit($this->browser->getCrawler()->selectButton('Download these lines')->form());
        $this->assertResponseHeaderSame('Content-Type', 'text/csv; charset=UTF-8', 'the upload had no .xlsx name, so the rejected lines come back as CSV');
        $this->assertStringContainsString('Nowhere', (string) $this->browser->getInternalResponse()->getContent());
        unlink($file);
    }

    public function testUpsertWithRulesAndCreatedRelations(): void
    {
        $token = $this->upload("Name;Cost;Cat\nArticle 01;10;Nowhere\nBrand new;\"5,5\";guides\n;3;News\n");
        $settings = [
            'fields' => [
                'title' => ['column' => 'Name', 'rules' => 'trim'],
                'price' => ['column' => 'Cost', 'rules' => 'multiply:2'],
                'category' => ['column' => 'Cat', 'rules' => ''],
                'status' => ['column' => '__fixed', 'rules' => 'draft'],
            ],
            'mode' => 'upsert',
            'keys' => ['title'],
            'createMissing' => '1',
        ];

        $this->browser->request('POST', '/admin/article/import', ['_token' => $token, '_step' => 'check', 'settings' => ['mode' => 'update', 'keys' => []] + $settings]);
        $this->assertResponseStatusCodeSame(422);
        $this->assertSelectorTextContains('.alert', 'Choose the fields that find existing records');

        $this->browser->request('POST', '/admin/article/import', ['_token' => $token, '_step' => 'check', 'settings' => ['fields' => ['price' => ['column' => 'Cost', 'rules' => 'nope:1']]] + $settings]);
        $this->assertResponseStatusCodeSame(422, 'unknown rule');

        $articles = $this->em()->getRepository(Article::class);
        $count = $articles->count();
        $this->browser->request('POST', '/admin/article/import', ['_token' => $token, '_step' => 'check', 'settings' => $settings]);
        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('.alert', '2 lines can be imported, 1 have problems');
        $this->assertAnySelectorTextContains('.alert', 'To create: 1, to update: 1, skipped: 0.');
        $this->assertSame($count, $articles->count(), 'the check saves nothing');
        $this->assertSame(0, $this->em()->getRepository(Category::class)->count(['name' => 'Nowhere']), 'nor related records');

        $this->browser->request('POST', '/admin/article/import', ['_token' => $token, '_step' => 'import', 'settings' => $settings]);
        $this->assertSelectorTextContains('.alert', '1 records created, 1 updated, 1 lines skipped.');
        $this->em()->clear();
        $articles = $this->em()->getRepository(Article::class);
        $one = $articles->findOneBy(['title' => 'Article 01']);
        $this->assertNotNull($one);
        $this->assertSame(20.0, $one->getPrice(), 'multiply:2');
        $this->assertSame(ArticleStatus::Draft, $one->getStatus(), 'fixed value');
        $this->assertSame('Nowhere', $one->getCategory()?->getName(), 'created on the fly');
        $new = $articles->findOneBy(['title' => 'Brand new']);
        $this->assertSame(11.0, $new?->getPrice());
        $this->assertSame('Guides', $new?->getCategory()?->getName(), 'found case-insensitively');
        $this->assertSame($count + 1, $articles->count());
    }

    public function testANameThatStartsWithANumberIsNoId(): void
    {
        $token = $this->upload("Name;Cat\nBrand new;2 rivers\n");
        $this->browser->request('POST', '/admin/article/import', ['_token' => $token, '_step' => 'import', 'settings' => [
            'fields' => ['title' => ['column' => 'Name'], 'category' => ['column' => 'Cat'], 'status' => ['column' => '__fixed', 'rules' => 'draft']], 'mode' => 'create', 'createMissing' => '1',
        ]]);
        $this->assertSame('2 rivers', $this->em()->getRepository(Article::class)->findOneBy(['title' => 'Brand new'])?->getCategory()?->getName());
    }

    /** Settings saved as a profile, downloaded as JSON, applied to the next file; the import is listed and undone. */
    public function testProfilesHistoryAndUndo(): void
    {
        $token = $this->upload("Name;Cost;Cat\nArticle 01;10;Nowhere\nBrand new;5;Guides\n");
        $settings = [
            'fields' => ['title' => ['column' => 'Name', 'rules' => ''], 'price' => ['column' => 'Cost', 'rules' => 'multiply:2'], 'category' => ['column' => 'Cat', 'rules' => '']],
            'mode' => 'upsert', 'keys' => ['title'], 'createMissing' => '1',
        ];
        $this->browser->request('POST', '/admin/article/import', ['_token' => $token, '_step' => 'profile_save', 'profile_name' => '', 'settings' => $settings]);
        $this->assertResponseStatusCodeSame(422, 'a name is needed');
        $this->browser->request('POST', '/admin/article/import', ['_token' => $token, '_step' => 'profile_save', 'profile_name' => 'Supplier X', 'settings' => $settings]);
        $this->assertResponseIsSuccessful();
        $this->assertSelectorExists('select[name="profile"] option[value="Supplier X"][selected]');
        $this->browser->request('POST', '/admin/article/import', ['_token' => $token, '_step' => 'profile_json', 'profile_name' => 'Supplier X', 'settings' => $settings]);
        $json = json_decode((string) $this->browser->getInternalResponse()->getContent(), true);
        $this->assertIsArray($json);
        $this->assertSame('Supplier X', $json['name']);
        $this->assertSame('multiply:2', $json['settings']['fields']['price']['rules']);

        $this->browser->request('POST', '/admin/article/import', ['_token' => $token, '_step' => 'import', 'profile_name' => 'Supplier X', 'settings' => $settings]);
        $this->assertResponseRedirects('/admin/article');
        $articles = $this->em()->getRepository(Article::class);
        $this->assertSame(20.0, $articles->findOneBy(['title' => 'Article 01'])?->getPrice());
        $this->assertNotNull($this->em()->getRepository(Category::class)->findOneBy(['name' => 'Nowhere']));

        $crawler = $this->browser->request('GET', '/admin/article/import');
        $this->assertAnySelectorTextContains('td', 'Supplier X');
        $this->assertSelectorExists('button[value="undo"]');
        $this->assertSelectorExists('select[name="profile"] option[value="Supplier X"]', 'the profile can be applied to the next file');

        $em = $this->em(); // the request rebooted the kernel
        $new = $em->getRepository(Article::class)->findOneBy(['title' => 'Brand new']);
        $this->assertNotNull($new);
        $new->setTitle('Brand new, edited by hand');
        $em->flush();
        $this->browser->submit($crawler->filter('button[value="undo"]')->form());
        $this->assertResponseRedirects('/admin/article/import');
        $this->browser->followRedirect();
        $this->assertSelectorTextContains('.admin-toast', '2 changes reversed, 1 kept');
        $this->assertAnySelectorTextContains('td', 'Undone on');
        $this->assertSelectorNotExists('button[value="undo"]');
        $one = $articles->findOneBy(['title' => 'Article 01']);
        $this->assertNull($one?->getPrice(), 'values put back');
        $this->assertSame('Guides', $one?->getCategory()?->getName());
        $this->assertNotNull($articles->findOneBy(['title' => 'Brand new, edited by hand']), 'changed since: kept');
        $this->assertNull($this->em()->getRepository(Category::class)->findOneBy(['name' => 'Nowhere']), 'created on the fly, no longer used: deleted');

        $file = (string) tempnam(sys_get_temp_dir(), 'csv');
        file_put_contents($file, "Name;Cost\nOther;3\n");
        $form = $this->browser->request('GET', '/admin/article/import')->selectButton('Read the file')->form();
        $form['file']->upload($file);
        $form['profile']->select('Supplier X');
        $this->browser->submit($form);
        unlink($file);
        $this->assertSelectorExists('input[name="settings[fields][price][rules]"][value="multiply:2"]');
        $this->assertSelectorTextContains('.alert-warning', 'Cat');
    }

    /** Uploads a CSV to the article import and returns the form's CSRF token. */
    /** A preset (docs/examples ArticlePresets) listed apart, applied with its column alternatives, adjusted, restored. */
    public function testPresets(): void
    {
        $crawler = $this->browser->request('GET', '/admin/article/import');
        $this->assertSelectorExists('select[name="profile"] optgroup option[value="WordPress posts"]', 'listed with the ready-made profiles');

        $file = (string) tempnam(sys_get_temp_dir(), 'csv');
        file_put_contents($file, "ID;POST_TITLE;post_status;Categories\n1;From WordPress;publish;Guides\n2;Another post;draft;Guides\n");
        $form = $crawler->selectButton('Read the file')->form();
        $form['file']->upload($file);
        $form['profile']->select('WordPress posts');
        $crawler = $this->browser->submit($form);
        unlink($file);
        $this->assertSelectorExists('select[name="settings[fields][title][column]"] option[value="POST_TITLE"][selected]', 'the first alternative found, as the file spells it');
        $this->assertSelectorExists('select[name="settings[fields][category][column]"] option[value="Categories"][selected]', 'a later alternative');
        $this->browser->submit($crawler->selectButton('Check every line')->form());
        $this->browser->submit($this->browser->getCrawler()->selectButton('Import 2 valid lines')->form());
        $this->assertSame(ArticleStatus::Published, $this->em()->getRepository(Article::class)->findOneBy(['title' => 'From WordPress'])?->getStatus(), 'the preset\'s rules');

        $token = $this->upload("post_title\nX\n");
        $settings = ['fields' => ['title' => ['column' => 'post_title', 'rules' => 'upper']], 'mode' => 'create'];
        $this->browser->request('POST', '/admin/article/import', ['_token' => $token, '_step' => 'profile_save', 'profile_name' => 'WordPress posts', 'settings' => $settings]);
        $this->browser->request('POST', '/admin/article/import', ['_token' => $token, '_step' => 'profile_load', 'profile' => 'WordPress posts']);
        $this->assertSelectorExists('input[name="settings[fields][title][rules]"][value="upper"]', 'saving under its name adjusts the preset');
        $this->browser->request('POST', '/admin/article/import', ['_token' => $token, '_step' => 'profile_delete', 'profile' => 'WordPress posts']);
        $this->assertSelectorTextContains('.admin-toast', 'Preset "WordPress posts" restored.');
        $this->browser->request('POST', '/admin/article/import', ['_token' => $token, '_step' => 'profile_load', 'profile' => 'WordPress posts']);
        $this->assertSelectorExists('select[name="settings[mode]"] option[value="upsert"][selected]', 'the preset again');

        $this->browser->request('GET', '/admin/article');
        $this->assertSelectorExists('a[href="/admin/article/export/custom?profile=Newsletter&download=1"]', 'export presets in the list\'s Export menu');
        $this->browser->request('GET', '/admin/article/export/custom?profile=Newsletter&download=1');
        $this->assertResponseHeaderSame('Content-Type', XlsxWriter::MIME_TYPE);
    }

    private function upload(string $csv): string
    {
        $file = (string) tempnam(sys_get_temp_dir(), 'csv');
        file_put_contents($file, $csv);
        $crawler = $this->browser->request('GET', '/admin/article/import');
        $form = $crawler->selectButton('Read the file')->form();
        $form['file']->upload($file);
        $crawler = $this->browser->submit($form);
        unlink($file);
        $this->assertResponseIsSuccessful();

        return (string) $crawler->filter('input[name="_token"]')->attr('value');
    }

    private function em(): EntityManagerInterface
    {
        return static::getContainer()->get(EntityManagerInterface::class);
    }
}
