<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Tests\Functional;

use AjroudSoftwares\AdminBundle\Tests\App\DemoData;
use App\Entity\Article;
use App\Entity\ArticleStatus;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Custom actions of docs/examples/src/Admin/ArticleAdmin.php (publish: row; archive: batch), the built-in
 * "delete selected", dialogs and the CSV export. Demo data: articles 4, 8… 24 are drafts.
 */
final class ActionsTest extends WebTestCase
{
    private KernelBrowser $browser;

    protected function setUp(): void
    {
        $this->browser = static::createClient([], ['PHP_AUTH_USER' => 'admin', 'PHP_AUTH_PW' => 'admin']);
        DemoData::load($this->em());
    }

    public function testRowActionRunsFromTheListAndReportsErrors(): void
    {
        $draft = $this->article('Article 08');
        $crawler = $this->browser->request('GET', '/admin/article?sort=title&dir=asc');
        $button = $crawler->filter(\sprintf('button[formaction^="/admin/article/action/publish?id=%d"]', $draft->getId()));
        $this->assertCount(1, $button);
        $this->assertSelectorTextContains('[data-admin-batchbar]', 'Archive');
        $this->assertSelectorTextContains('[data-admin-batchbar]', 'Delete selected');

        $this->browser->request('POST', (string) $button->attr('formaction'), ['_token' => $button->attr('value')]);
        $this->assertResponseRedirects('/admin/article?sort=title&dir=asc', null, 'back to the list the action started from');
        $this->browser->followRedirect();
        $this->assertSelectorTextContains('.admin-toast', '"Article 08" is published.');
        $this->assertSame(ArticleStatus::Published, $this->article('Article 08')->getStatus());

        $this->browser->request('POST', (string) $button->attr('formaction'), ['_token' => $button->attr('value')]);
        $this->browser->followRedirect();
        $this->assertSelectorTextContains('.admin-toast-danger', 'is already published');

        $this->browser->request('POST', (string) $button->attr('formaction'), ['_token' => 'forged']);
        $this->assertResponseStatusCodeSame(403);
    }

    public function testBatchActionIsConfirmedFirst(): void
    {
        $ids = [$this->article('Article 01')->getId(), $this->article('Article 02')->getId()];
        $this->browser->request('POST', '/admin/article/action/archive', ['ids' => array_map('strval', $ids), 'back' => '/admin/article']);
        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('.admin-confirm', 'Run "Archive" on these 2 records?');
        $this->assertSame(ArticleStatus::Published, $this->article('Article 01')->getStatus(), 'nothing happens before confirming');

        $this->browser->submit($this->browser->getCrawler()->selectButton('Archive')->form());
        $this->assertResponseRedirects('/admin/article');
        $this->em()->clear();
        $this->assertSame(ArticleStatus::Archived, $this->em()->find(Article::class, $ids[0])?->getStatus());

        $this->browser->request('POST', '/admin/article/action/archive', ['ids' => []]);
        $this->browser->followRedirect();
        $this->assertSelectorTextContains('.admin-toasts', 'Select at least one row first.');
    }

    public function testDeleteSelectedInADialog(): void
    {
        $ids = array_map('strval', [$this->article('Article 03')->getId(), $this->article('Article 05')->getId()]);
        $this->browser->request('POST', '/admin/article/action/delete-selected', ['ids' => $ids], [], ['HTTP_X_ADMIN_MODAL' => '1']);
        $this->assertSelectorExists('.admin-modal-page h1');
        $this->assertSelectorNotExists('.admin-sidebar', 'a dialog gets the page without the layout');

        $form = $this->browser->getCrawler()->selectButton('Delete selected')->form();
        $this->browser->request('POST', '/admin/article/action/delete-selected', $form->getPhpValues(), [], ['HTTP_X_ADMIN_MODAL' => '1']);
        $this->assertResponseStatusCodeSame(204);
        $this->assertSame('/admin/article', $this->browser->getResponse()->headers->get('X-Admin-Modal-Done'));
        $this->em()->clear();
        $this->assertNull($this->em()->find(Article::class, (int) $ids[0]));
    }

    public function testCsvExportFollowsTheFilters(): void
    {
        $this->browser->request('GET', '/admin/article/export?filter[status]=draft&sort=title&dir=asc');
        $this->assertResponseIsSuccessful();
        $this->assertStringStartsWith('text/csv', (string) $this->browser->getResponse()->headers->get('Content-Type'));
        // The client already ran the streamed response: its output is in the internal response.
        $lines = array_values(array_filter(explode("\n", $this->browser->getInternalResponse()->getContent())));

        $this->assertStringStartsWith("\u{FEFF}Id,Title,Category,Cover,Status,Featured,\"Published on\"", $lines[0]);
        $this->assertCount(7, $lines, 'header + the 6 drafts');
        $this->assertStringContainsString(',"Article 04",', $lines[1]);
        $this->assertStringContainsString(',Draft,', $lines[1]);
        $this->assertStringContainsString('2026-11-04 10:00', $lines[1]);
    }

    public function testChildrenAreAddedFromTheParentPage(): void
    {
        $guides = $this->em()->getRepository(\App\Entity\Category::class)->findOneBy(['name' => 'Guides']);
        $id = $guides?->getId();
        $crawler = $this->browser->request('GET', "/admin/category/$id");
        $this->assertSelectorExists('.admin-children table tbody tr');
        $this->assertSelectorNotExists('.admin-children th:contains("Category")', 'the back-reference column is left out');
        $add = $crawler->filter('.admin-children a[data-admin-modal][href*="prefill"]');
        $this->assertSame("/admin/article/new?prefill%5Bcategory%5D=$id&back=/admin/category/$id", $add->attr('href'));

        // The dialog gets the form without the layout, with the category preselected.
        $crawler = $this->browser->request('GET', (string) $add->attr('href'), [], [], ['HTTP_X_ADMIN_MODAL' => '1']);
        $this->assertSelectorNotExists('.admin-sidebar');
        $this->assertSelectorExists(\sprintf('select[name="entity[category]"] option[value="%d"][selected]', $id));
        $form = $crawler->selectButton('Save')->form(['entity[title]' => 'Child article', 'entity[price]' => '120.5']);
        $this->browser->request('POST', (string) $add->attr('href'), $form->getPhpValues(), [], ['HTTP_X_ADMIN_MODAL' => '1']);
        $this->assertResponseStatusCodeSame(204);
        $this->assertSame("/admin/category/$id", $this->browser->getResponse()->headers->get('X-Admin-Modal-Done'), 'back to the parent');

        $child = $this->article('Child article');
        $this->assertSame('Guides', $child->getCategory()?->getName());
        $this->browser->request('GET', '/admin/article/' . $child->getId());
        $this->assertSelectorTextContains('.admin-detail', '€120.50');

        $this->browser->request('GET', '/admin/article/new?prefill[category]=999999');
        $this->assertSelectorNotExists('select[name="entity[category]"] option[selected][value="999999"]', 'unknown ids are ignored');
    }

    public function testExtensionAddsAFieldAndAnActionToAnotherAdmin(): void
    {
        // docs/examples/src/Admin/CategoryPublishingExtension.php extends CategoryAdmin.
        $guides = $this->em()->getRepository(\App\Entity\Category::class)->findOneBy(['name' => 'Guides']);
        $id = $guides?->getId();
        $this->browser->request('GET', "/admin/category/$id/edit");
        $this->assertSelectorTextContains('form', 'Shown in the article list.');

        $crawler = $this->browser->request('GET', "/admin/category/action/publish-drafts?id=$id");
        $this->assertResponseIsSuccessful();
        $this->browser->submit($crawler->filter('.admin-confirm form')->form());
        $this->assertResponseRedirects();
        $this->browser->followRedirect();
        $this->assertSelectorTextContains('.admin-toast', 'drafts published in "Guides"');
        $this->em()->clear();
        $drafts = $this->em()->getRepository(Article::class)->findBy(['category' => $id, 'status' => ArticleStatus::Draft]);
        $this->assertSame([], $drafts);
    }

    public function testActionsNeedTheAdminRole(): void
    {
        $this->browser->setServerParameters(['PHP_AUTH_USER' => 'editor', 'PHP_AUTH_PW' => 'editor']);
        $this->browser->request('POST', '/admin/article/action/archive', ['ids' => ['1']]);
        $this->assertResponseStatusCodeSame(403);
        $this->browser->request('GET', '/admin/article/export');
        $this->assertResponseStatusCodeSame(403);
    }

    private function article(string $title): Article
    {
        $this->em()->clear();
        $article = $this->em()->getRepository(Article::class)->findOneBy(['title' => $title]);
        $this->assertNotNull($article);

        return $article;
    }

    private function em(): EntityManagerInterface
    {
        $em = static::getContainer()->get('doctrine.orm.entity_manager');
        \assert($em instanceof EntityManagerInterface);

        return $em;
    }
}
