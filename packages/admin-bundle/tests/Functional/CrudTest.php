<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Tests\Functional;

use AjroudSoftwares\AdminBundle\Resource\Admin;
use AjroudSoftwares\AdminBundle\Tests\App\DemoData;
use App\Admin\CategoryAdmin;
use App\Entity\Article;
use App\Entity\ArticleStatus;
use App\Entity\Category;
use Doctrine\ORM\EntityManagerInterface;
use Gedmo\Translatable\Entity\Translation;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * The five pages of an admin, through the documented examples: ArticleAdmin (customised) and CategoryAdmin (empty).
 * Demo data: 25 visible articles (20 per page), 1 archived article hidden by ArticleAdmin::query().
 */
final class CrudTest extends WebTestCase
{
    private KernelBrowser $browser;

    protected function setUp(): void
    {
        $this->browser = static::createClient([], ['PHP_AUTH_USER' => 'admin', 'PHP_AUTH_PW' => 'admin']);
        DemoData::load($this->em());
    }

    public function testListPaginatesSortsAndHidesOutOfScopeRecords(): void
    {
        $crawler = $this->browser->request('GET', '/admin/article');

        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextSame('h1', 'Articles');
        $this->assertCount(20, $crawler->filter('tbody tr'));
        $this->assertSelectorTextContains('.admin-list-footer', '1–20 of 25');
        $this->assertSelectorTextSame('tbody tr:first-child td:nth-child(3)', 'Article 25', 'default sort: publishedAt DESC');
        // docs/examples/templates/admin/article/field/status.html.twig overrides one field of one admin.
        $this->assertSelectorTextSame('tbody tr:first-child td:nth-child(6) .badge.text-bg-success', 'Published');
        $this->assertStringNotContainsString('Old archived article', $crawler->text());
        $this->assertSelectorExists('.admin-nav-link.active[href="/admin/article"]');

        $crawler = $this->browser->request('GET', '/admin/article?page=2');
        $this->assertCount(5, $crawler->filter('tbody tr'));

        $this->browser->request('GET', '/admin/article?sort=title&dir=asc');
        $this->assertSelectorTextSame('tbody tr:first-child td:nth-child(3)', 'Article 01');
        $this->assertSelectorExists('th[aria-sort="ascending"]');

        $this->browser->request('GET', '/admin/article?sort=summary');
        $this->assertSelectorNotExists('th[aria-sort]', 'textarea fields are not sortable: the default sort applies');
    }

    public function testSearchAndFilters(): void
    {
        $this->browser->request('GET', '/admin/article?q=article 1');
        $this->assertSelectorTextContains('.admin-list-footer', 'of 11', 'titles "Article 10"–"19", and the summary of article 1');

        $crawler = $this->browser->request('GET', '/admin/article?filter[status]=draft&filter[featured]=1');
        $this->assertCount(1, $crawler->filter('tbody tr'), 'drafts: every 4th article; featured: every 5th → article 20');
        $this->assertSelectorTextSame('tbody tr td:nth-child(3)', 'Article 20');
        $this->assertCount(2, $crawler->filter('.admin-chip:not(.admin-chip-clear)'));
        $this->assertSelectorTextContains('.admin-chips', 'Status: Draft');

        $category = $this->em()->getRepository(\App\Entity\Category::class)->findOneBy(['name' => 'Guides']);
        $crawler = $this->browser->request('GET', '/admin/article?filter[category]=' . $category?->getId() . '&filter[publishedAt][from]=2026-11-20');
        $this->assertSelectorTextContains('.admin-list-footer', 'of 2', 'Guides = articles 1, 4, 7…; from the 20th: 22 and 25');

        $this->browser->request('GET', '/admin/article?q=nothing-matches');
        $this->assertSelectorTextContains('.admin-empty', 'No record matches your search');

        $article = $this->em()->getRepository(Article::class)->findOneBy(['title' => 'Article 03']);
        $this->assertNotNull($article);
        $this->em()->getRepository(Translation::class)->translate($article, 'title', 'fr', 'Bonjour traduit');
        $this->em()->flush();
        $crawler = $this->browser->request('GET', '/admin/article?q=BONJOUR');
        $this->assertCount(1, $crawler->filter('tbody tr'), 'the search covers translations');
        $this->assertSelectorTextSame('tbody tr td:nth-child(3)', 'Article 03');
    }

    public function testCreateWithValidationThenSaveAndContinue(): void
    {
        $crawler = $this->browser->request('GET', '/admin/article/new');
        $this->assertSelectorTextSame('h1', 'Add article');
        $this->assertSelectorExists('select[name="entity[category]"] option');
        $this->assertSelectorNotExists('[name="entity[publishedAt]"]', 'hideOnCreate()');
        $this->assertSelectorTextContains('#entity_summary_help', 'Shown in lists and search results.');

        $this->browser->submit($crawler->selectButton('Save')->form(['entity[title]' => '']));
        $this->assertResponseStatusCodeSame(422);
        $this->assertSelectorTextContains('.admin-error-summary', 'Title');

        $this->browser->submit($this->browser->getCrawler()->selectButton('Save and continue editing')->form([
            'entity[title]' => 'Fresh article',
            'entity[status]' => 'published',
            'entity[featured]' => true,
        ]));
        $article = $this->em()->getRepository(Article::class)->findOneBy(['title' => 'Fresh article']);
        $this->assertNotNull($article);
        $this->assertTrue($article->isFeatured());
        $this->assertNotNull($article->getPublishedAt(), 'set by the admin\'s beforeSave()');
        $this->assertResponseRedirects('/admin/article/' . $article->getId() . '/edit');
        $this->browser->followRedirect();
        $this->assertSelectorTextContains('.admin-toast', 'Fresh article was added.');
        $this->assertSelectorTextSame('h1', 'Edit Fresh article');
        $this->assertSelectorExists('input[type="datetime-local"][name="entity[publishedAt]"]', 'still on the edit form');
    }

    public function testInlineEditFromTheList(): void
    {
        $article = $this->em()->getRepository(Article::class)->findOneBy(['status' => ArticleStatus::Published]);
        $this->assertNotNull($article);
        $id = $article->getId();
        $featured = $article->isFeatured();

        $this->browser->request('GET', '/admin/article');
        $this->assertSelectorExists('[data-admin-inline$="/field/featured"][data-admin-inline-toggle]');
        $this->assertSelectorExists('[data-admin-inline$="/field/status"]');
        $this->assertSelectorNotExists('[data-admin-inline$="/field/title"]', 'not editableInList()');

        $crawler = $this->browser->request('GET', "/admin/article/$id/field/status");
        $this->assertResponseIsSuccessful();
        $this->assertSelectorExists('select[name="entity[status]"]');
        $this->assertSelectorNotExists('[name="entity[title]"]', 'only the edited field');
        $token = $crawler->filter('[name="entity[_token]"]')->attr('value');

        $this->browser->request('POST', "/admin/article/$id/field/status", ['entity' => ['status' => 'nope', '_token' => $token]]);
        $this->assertResponseStatusCodeSame(422);
        $this->assertSelectorExists('select[name="entity[status]"]', 'the form again, with its error');

        $this->browser->request('POST', "/admin/article/$id/field/status", ['entity' => ['status' => 'draft', '_token' => $token]]);
        $this->assertResponseIsSuccessful();
        $this->assertStringContainsString('Draft', (string) $this->browser->getResponse()->getContent(), 'the new display of the cell');

        $this->browser->request('POST', "/admin/article/$id/field/featured", ['entity' => ['_token' => $token] + ($featured ? [] : ['featured' => '1'])]);
        $this->assertResponseIsSuccessful();
        $this->em()->clear();
        $saved = $this->em()->find(Article::class, $id);
        $this->assertSame(ArticleStatus::Draft, $saved?->getStatus());
        $this->assertSame(!$featured, $saved->isFeatured());

        $this->browser->request('POST', "/admin/article/$id/field/status", ['entity' => ['status' => 'draft']]);
        $this->assertResponseStatusCodeSame(422, 'no CSRF token');
        $this->browser->request('GET', "/admin/article/$id/field/title");
        $this->assertResponseStatusCodeSame(404);
    }

    public function testTranslatableFieldsAndRichText(): void
    {
        $article = $this->em()->getRepository(Article::class)->findOneBy(['title' => 'Article 02']);
        $id = $article?->getId();
        $crawler = $this->browser->request('GET', "/admin/article/$id/edit");

        $this->assertSame(['entity_title-tab-en', 'entity_title-tab-fr', 'entity_title-tab-ar'], $crawler->filter('[aria-controls^="entity_title-panel-"]')->each(static fn ($tab): string => (string) $tab->attr('id')), 'default locale (Gedmo: en) first');
        $this->assertSelectorExists('#entity_title-panel-fr[hidden] input[name="entity[title__fr]"][lang="fr"]');
        $this->assertSelectorExists('input[name="entity[title__ar]"][dir="rtl"]');
        $this->assertSelectorExists('#entity_title-tab-fr .admin-tab-missing', 'no French title yet');
        $this->assertSelectorExists('[data-admin-richtext] textarea[name="entity[content]"]');

        $this->browser->submit($crawler->selectButton('Save and continue editing')->form([
            'entity[title__fr]' => 'Article deux',
            'entity[title__ar]' => 'المقالة الثانية',
            'entity[content]' => '<p>Hello <strong>world</strong><script>alert(1)</script></p><p>' . str_repeat('قِصَّةٌ ', 3000) . 'end</p>',
        ]));
        $this->assertResponseRedirects("/admin/article/$id/edit");
        $this->em()->clear();
        $saved = $this->em()->find(Article::class, $id);
        $this->assertSame('Article 02', $saved?->getTitle(), 'the entity column keeps the default locale');
        $this->assertStringContainsString('<strong>world</strong>', (string) $saved?->getContent());
        $this->assertStringNotContainsString('<script', (string) $saved?->getContent(), 'rich text is sanitized on save');
        $this->assertStringContainsString(str_repeat('قِصَّةٌ ', 3000) . 'end', (string) $saved?->getContent(), 'a long text is saved whole');

        $crawler = $this->browser->request('GET', "/admin/article/$id");
        $this->assertSelectorTextContains('.admin-translations dd[lang="fr"]', 'Article deux');
        $this->assertSelectorTextContains('.admin-translations dd[lang="ar"][dir="rtl"]', 'المقالة الثانية');

        // Emptying a translation removes it.
        $crawler = $this->browser->request('GET', "/admin/article/$id/edit");
        $this->assertSelectorNotExists('#entity_title-tab-fr .admin-tab-missing');
        $this->browser->submit($crawler->selectButton('Save')->form(['entity[title__fr]' => '']));
        $repository = $this->em()->getRepository(\Gedmo\Translatable\Entity\Translation::class);
        \assert($repository instanceof \Gedmo\Translatable\Entity\Repository\TranslationRepository);
        $this->em()->clear();
        $translations = $repository->findTranslations($this->em()->find(Article::class, $id));
        $this->assertArrayNotHasKey('title', $translations['fr'] ?? []);
        $this->assertSame('المقالة الثانية', $translations['ar']['title'] ?? null);
    }

    public function testImageUploadReplaceAndRemove(): void
    {
        $id = $this->em()->getRepository(Article::class)->findOneBy(['title' => 'Article 04'])?->getId();
        $public = \dirname(__DIR__) . '/App/public/';
        $png = tempnam(sys_get_temp_dir(), 'img');
        // A real 1×1 PNG: the Image constraint reads the file.
        file_put_contents($png, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==', true));

        $crawler = $this->browser->request('GET', "/admin/article/$id/edit");
        $this->assertSelectorNotExists('input[name="entity[cover__remove]"]', 'nothing to remove yet');
        $form = $crawler->selectButton('Save and continue editing')->form();
        $form['entity[cover]']->upload($png);
        $this->browser->submit($form);
        $this->assertResponseRedirects("/admin/article/$id/edit");
        $this->em()->clear();
        $first = (string) $this->em()->find(Article::class, $id)?->getCover();
        $this->assertMatchesRegularExpression('#^uploads/article/\d{4}-\d{2}-\d{2}-img[a-z0-9]*-[a-f0-9]{6}\.png$#', $first);
        $this->assertFileExists($public . $first);

        $crawler = $this->browser->followRedirect();
        $this->assertSelectorExists('.admin-image-row img[src*="' . $first . '"]');
        $form = $crawler->selectButton('Save and continue editing')->form();
        $form['entity[cover]']->upload($png);
        $this->browser->submit($form);
        $this->em()->clear();
        $second = (string) $this->em()->find(Article::class, $id)?->getCover();
        $this->assertNotSame($first, $second);
        $this->assertFileDoesNotExist($public . $first, 'the replaced file is deleted');

        $crawler = $this->browser->followRedirect();
        $this->browser->submit($crawler->selectButton('Save')->form(['entity[cover__remove]' => true]));
        $this->em()->clear();
        $this->assertNull($this->em()->find(Article::class, $id)?->getCover());
        $this->assertFileDoesNotExist($public . $second);
    }

    public function testRelationAutocomplete(): void
    {
        $this->browser->request('GET', '/admin/category/autocomplete?q=gui');
        $this->assertResponseIsSuccessful();
        $results = json_decode((string) $this->browser->getResponse()->getContent(), true);
        $this->assertSame(['Guides'], array_column($results['results'] ?? [], 'text'));

        $article = $this->em()->getRepository(Article::class)->findOneBy(['title' => 'Article 06']);
        $crawler = $this->browser->request('GET', '/admin/article/' . $article?->getId() . '/edit');
        $this->assertSelectorExists('select[name="entity[category]"][data-admin-autocomplete="/admin/category/autocomplete"] option[selected]');
        $this->assertCount(2, $crawler->filter('select[name="entity[category]"] option'), 'only the current record (and the empty choice), not every category');

        $guides = $results['results'][0]['id'];
        $form = $crawler->selectButton('Save')->form();
        $form['entity[category]']->disableValidation()->setValue((string) $guides);
        $this->browser->submit($form);
        $this->assertResponseRedirects('/admin/article');
        $this->em()->clear();
        $this->assertSame('Guides', $this->em()->find(Article::class, $article?->getId())?->getCategory()?->getName());

        $crawler = $this->browser->request('GET', '/admin/article/' . $article?->getId() . '/edit');
        $form = $crawler->selectButton('Save')->form();
        $form['entity[category]']->disableValidation()->setValue('999999');
        $this->browser->submit($form);
        $this->assertResponseStatusCodeSame(422, 'an unknown or out-of-scope id is refused');

        $this->browser->setServerParameters(['PHP_AUTH_USER' => 'editor', 'PHP_AUTH_PW' => 'editor']);
        $this->browser->request('GET', '/admin/category/autocomplete?q=g');
        $this->assertResponseStatusCodeSame(403);
    }

    public function testMakeCommandWritesTheGuessedFields(): void
    {
        $tester = new CommandTester((new Application(static::$kernel ?? static::bootKernel()))->find('admin:make'));
        $tester->execute(['entity' => 'Article', '--group' => 'Content', '--dry-run' => true]);
        $code = $tester->getDisplay();

        $this->assertStringContainsString("#[AsAdmin(Article::class, group: 'Content')]", $code);
        $this->assertStringContainsString('use App\Entity\ArticleStatus;', $code);
        $this->assertStringContainsString("\$fields->choice('status', ArticleStatus::class);", $code);
        $this->assertStringContainsString("\$fields->relation('category');", $code);
        $this->assertStringContainsString("\$fields->dateTime('publishedAt');", $code);
        $this->assertStringNotContainsString("'articles'", $code);
    }

    public function testDetailAndScope(): void
    {
        $article = $this->em()->getRepository(Article::class)->findOneBy(['title' => 'Article 03']);
        $this->browser->request('GET', '/admin/article/' . $article?->getId());
        $this->assertSelectorTextSame('h1', 'Article 03');
        $this->assertSelectorTextContains('.admin-detail', 'Published on');
        $this->assertSelectorExists('.admin-detail a[href^="/admin/category/"]', 'relation links to its admin');

        $archived = $this->em()->getRepository(Article::class)->findOneBy(['status' => ArticleStatus::Archived]);
        $this->browser->request('GET', '/admin/article/' . $archived?->getId() . '/edit');
        $this->assertResponseStatusCodeSame(404);
    }

    /** SQLite compares anything with anything; other databases stop with an error. */
    public function testIdsAndFiltersThatAreNoNumbers(): void
    {
        foreach (['/admin/article/abc', '/admin/article/1x/edit', '/admin/article/99999999999'] as $url) {
            $this->browser->request('GET', $url);
            $this->assertResponseStatusCodeSame(404, $url);
        }
        $this->browser->request('GET', '/admin/article?f[category]=abc&f[id]=1x&f[price]=cheap');
        $this->assertResponseIsSuccessful();
        $this->assertSelectorCount(20, 'tbody tr', 'ignored, as other filters that make no sense');
    }

    public function testDeleteNeedsConfirmationAndToken(): void
    {
        $article = $this->em()->getRepository(Article::class)->findOneBy(['title' => 'Article 05']);
        $id = $article?->getId();

        $crawler = $this->browser->request('GET', "/admin/article/$id/delete");
        $this->assertSelectorTextSame('h1', 'Delete Article 05?');
        $this->assertNotNull($this->em()->find(Article::class, $id), 'GET never deletes');

        $this->browser->request('POST', "/admin/article/$id/delete", ['_token' => 'forged']);
        $this->assertResponseStatusCodeSame(403);

        $this->browser->submit($crawler->selectButton('Delete permanently')->form());
        $this->assertResponseRedirects('/admin/article');
        $this->em()->clear();
        $this->assertNull($this->em()->find(Article::class, $id));
    }

    public function testZeroConfigAdmin(): void
    {
        $crawler = $this->browser->request('GET', '/admin/category');
        $this->assertSelectorTextSame('h1', 'Categories');
        $this->assertCount(3, $crawler->filter('tbody tr'));
        $this->assertSame(['Id', 'Name'], $crawler->filter('thead th a')->each(static fn ($th): string => trim($th->text())));

        $crawler = $this->browser->request('GET', '/admin/category/new');
        $this->assertSelectorExists('input[name="entity[name]"][required]');
        $this->assertSelectorNotExists('[name="entity[id]"]');
        $this->assertSelectorNotExists('[name="entity[articles]"]', 'inverse side of a relation is not guessed');

        $this->assertSelectorTextSame('.admin-nav-heading', 'Content');
    }

    /** A record may refuse to be shown as text until it has a name, as a user without a login does. */
    public function testCreateFormDoesNotNameTheNewRecord(): void
    {
        $this->browser->disableReboot();
        static::getContainer()->set(CategoryAdmin::class, new class extends Admin {
            public function createEntity(string $class): object
            {
                return new class extends Category {
                    public function __toString(): string
                    {
                        throw new \LogicException('No name yet.');
                    }
                };
            }
        });
        $this->browser->request('GET', '/admin/category/new');
        $this->assertResponseIsSuccessful();
    }

    public function testUsersWithoutTheRoleSeeNothing(): void
    {
        $this->browser->setServerParameters(['PHP_AUTH_USER' => 'editor', 'PHP_AUTH_PW' => 'editor']);
        $this->browser->request('GET', '/admin/article');
        $this->assertResponseStatusCodeSame(403);
        $this->browser->request('GET', '/admin/');
        $this->assertResponseStatusCodeSame(403, 'the dashboard needs ajroud_admin.role too');
    }

    public function testDebugCommand(): void
    {
        $tester = new CommandTester((new Application(static::$kernel ?? static::bootKernel()))->find('admin:debug'));
        $tester->execute(['admin' => 'article', '--format' => 'json']);
        $data = json_decode($tester->getDisplay(), true);

        $this->assertIsArray($data);
        $this->assertSame('ajroud_admin_article_edit', $data['actions'][2]['route']);
        $this->assertSame(['title', 'text'], [$data['fields'][1]['name'], $data['fields'][1]['type']]);
        $this->assertSame('@AjroudAdmin/crud/index.html.twig', end($data['templates'][0]['candidates']));
    }

    private function em(): EntityManagerInterface
    {
        $em = static::getContainer()->get('doctrine.orm.entity_manager');
        \assert($em instanceof EntityManagerInterface);

        return $em;
    }
}
