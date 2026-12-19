<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Tests\Functional;

use AjroudSoftwares\AdminBundle\Export\XlsxWriter;
use AjroudSoftwares\AdminBundle\Import\XlsxReader;
use AjroudSoftwares\AdminBundle\Tests\App\DemoData;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/** Export page: columns with related fields, period, formats, list filters, profiles and the list's Export menu. */
final class ExportProfileTest extends WebTestCase
{
    private KernelBrowser $browser;

    protected function setUp(): void
    {
        $this->browser = static::createClient([], ['PHP_AUTH_USER' => 'admin', 'PHP_AUTH_PW' => 'admin']);
        DemoData::load(static::getContainer()->get(EntityManagerInterface::class));
    }

    public function testColumnsPeriodFormatsAndProfiles(): void
    {
        $this->browser->request('GET', '/admin/article?q=Article');
        $this->assertSelectorExists('a[href="/admin/article/export/custom?list=q%3DArticle"]', 'the Export menu opens the page with the list\'s search');

        $crawler = $this->browser->request('GET', '/admin/article/export/custom?list=q%3DArticle');
        $this->assertResponseIsSuccessful();
        $this->assertSelectorExists('select[name^="settings[columns]"] option[value="title"][selected]', 'the list\'s columns to start with');
        $this->assertSelectorExists('option[value="category.name"]', 'fields of related records');
        $token = (string) $crawler->filter('input[name="_token"]')->attr('value');

        $settings = [
            'columns' => [
                ['position' => '2', 'path' => 'category.name', 'title' => 'Cat'],
                ['position' => '1', 'path' => 'title', 'title' => ''],
                ['position' => '3', 'path' => 'featured', 'title' => 'Top'],
                ['position' => '4', 'path' => 'publishedAt', 'title' => 'On'],
                ['position' => '5', 'path' => '', 'title' => 'ignored'],
            ],
            'format' => 'csv', 'delimiter' => ';', 'encoding' => 'UTF-8', 'decimal' => ',', 'dateFormat' => 'd/m/Y', 'header' => '1',
            'period' => ['field' => 'publishedAt', 'range' => 'custom', 'from' => '2026-11-01', 'to' => '2026-11-05'],
        ];
        $this->browser->request('POST', '/admin/article/export/custom', ['_token' => $token, '_step' => 'preview', 'list' => 'q=Article', 'settings' => $settings]);
        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('thead', 'Title');
        $this->assertCount(5, $this->browser->getCrawler()->filter('.card:last-child tbody tr'), 'Nov 1 to 5 included');

        $this->browser->request('POST', '/admin/article/export/custom', ['_token' => $token, '_step' => 'download', 'list' => 'q=Article', 'settings' => $settings]);
        $csv = (string) $this->browser->getInternalResponse()->getContent();
        $this->assertStringStartsWith("\u{FEFF}Title;Cat;Top;On\n", $csv);
        $this->assertStringContainsString("\"Article 01\";Guides;0;\"01/11/2026 10:00\"\n", $csv);
        $this->assertSame(6, substr_count($csv, "\n"));

        $this->browser->request('POST', '/admin/article/export/custom', ['_token' => $token, '_step' => 'download', 'list' => '', 'settings' => ['format' => 'json'] + $settings]);
        $json = json_decode((string) $this->browser->getInternalResponse()->getContent(), true);
        $this->assertIsArray($json);
        $this->assertSame(['Title' => 'Article 05', 'Cat' => 'Releases', 'Top' => true, 'On' => '05/11/2026 10:00'], $json[0], 'the list\'s default sort, newest first');

        $this->browser->request('POST', '/admin/article/export/custom', ['_token' => $token, '_step' => 'preview', 'settings' => ['columns' => []] + $settings]);
        $this->assertResponseStatusCodeSame(422);

        $this->browser->request('POST', '/admin/article/export/custom', ['_token' => $token, '_step' => 'profile_save', 'profile_name' => 'Accountant', 'settings' => $settings]);
        $this->assertResponseIsSuccessful();
        $this->browser->request('GET', '/admin/article');
        $this->assertSelectorExists('a[href="/admin/article/export/custom?profile=Accountant&download=1"]');
        $this->browser->request('GET', '/admin/article/export/custom?profile=Accountant&download=1');
        $this->assertStringStartsWith("\u{FEFF}Title;Cat;Top;On\n", (string) $this->browser->getInternalResponse()->getContent());
        $this->browser->request('GET', '/admin/article/export/custom?profile=Nope');
        $this->assertResponseStatusCodeSame(404);
    }

    /** A column of a children field exports one row per child, the parent's columns repeated. */
    public function testExcel(): void
    {
        $this->browser->request('GET', '/admin/article');
        $this->assertSelectorExists('a[href="/admin/article/export/custom?format=xlsx&download=1"]', 'the Export menu has the list as Excel');

        $this->browser->request('GET', '/admin/article/export/custom?format=xlsx&download=1');
        $this->assertResponseHeaderSame('Content-Type', XlsxWriter::MIME_TYPE);
        $file = (string) tempnam(sys_get_temp_dir(), 'xlsx');
        file_put_contents($file, (string) $this->browser->getResponse()->getContent());
        [$header, $rows] = XlsxReader::read($file);
        unlink($file);
        $this->assertContains('Title', $header);
        $this->assertNotSame([], $rows);
    }

    public function testOneRowPerChild(): void
    {
        $crawler = $this->browser->request('GET', '/admin/category/export/custom');
        $this->assertSelectorExists('option[value="articles.title"]');
        $this->browser->request('POST', '/admin/category/export/custom', [
            '_token' => (string) $crawler->filter('input[name="_token"]')->attr('value'), '_step' => 'download',
            'settings' => ['format' => 'json', 'columns' => [['position' => '1', 'path' => 'name', 'title' => 'Category'], ['position' => '2', 'path' => 'articles.title', 'title' => 'Article']]],
        ]);
        $rows = json_decode((string) $this->browser->getInternalResponse()->getContent(), true);
        $this->assertIsArray($rows);
        $this->assertCount(25, $rows, 'one row per article of each category');
        $this->assertContains(['Category' => 'Guides', 'Article' => 'Article 01'], $rows);
    }
}
