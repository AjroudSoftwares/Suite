<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Tests\Functional;

use App\Entity\Guide;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;

/** Workflow, right to publish, state of each language. */
final class PublishingTest extends PublishingTestCase
{
    public function testFromDraftToPublished(): void
    {
        $id = $this->id('Draft guide');
        $this->assertSame(['submit'], $this->buttons($id));
        $this->press($id, 'submit');
        $this->assertSame('in_review', $this->guide($id)->getStatus()->value);
        $this->assertSame([], $this->buttons($id), 'the rest needs the right to publish');

        $this->as('reviewer');
        $this->assertSame(['approve', 'publish', 'request_changes'], $this->buttons($id));
        $this->site("/en/guides/$id", 404);
        $this->press($id, 'approve');
        $this->press($id, 'publish');
        $this->assertSame(['unpublish'], $this->buttons($id));
        $this->site("/en/guides/$id", 200);
        $this->press($id, 'unpublish');
        $this->site("/en/guides/$id", 404);
    }

    public function testATransitionIsCheckedOnTheServer(): void
    {
        $id = $this->id('Draft guide');
        $token = $this->browser->request('GET', "/admin/guide/$id")->filter('input[name="_token"]')->attr('value');
        $url = "/admin/guide/$id/transition";
        $this->browser->request('POST', $url, ['_token' => $token, 'transition' => 'publish', 'locale' => 'en']);
        $this->assertStringContainsString('needs the right to publish', $this->follow());
        $this->browser->request('POST', $url, ['_token' => 'wrong', 'transition' => 'submit', 'locale' => 'en']);
        $this->assertResponseStatusCodeSame(403);
        $this->browser->request('POST', $url, ['_token' => $token, 'transition' => 'approve', 'locale' => 'en']);
        $this->assertStringContainsString('no longer possible', $this->follow());
        $this->browser->request('POST', $url, ['_token' => $token, 'transition' => 'submit', 'locale' => 'xx']);
        $this->assertResponseRedirects();
        $this->as('reader');
        $this->browser->request('POST', $url, ['_token' => $token, 'transition' => 'submit', 'locale' => 'en']);
        $this->assertResponseStatusCodeSame(403);
        $this->assertSame('draft', $this->guide($id)->getStatus()->value);
        $this->browser->request('GET', $url);
        $this->assertResponseStatusCodeSame(405);
    }

    public function testValidationBeforePublishing(): void
    {
        $id = $this->id('Draft guide');
        $this->guide($id)->setBody(null);
        $this->em()->flush();
        $this->press($id, 'submit');
        $this->as('reviewer');
        $this->press($id, 'publish');
        $this->assertStringContainsString('Not ready to be published', $this->follow());
        $this->assertSame('in_review', $this->guide($id)->getStatus()->value);
    }

    public function testTheStateIsNotInTheFormAndANewRecordIsADraft(): void
    {
        $this->as('admin');
        $crawler = $this->browser->request('GET', '/admin/guide/new');
        $this->assertCount(0, $crawler->filter('[name*="[status]"]'));
        $form = $crawler->selectButton('Save')->form();
        $prefix = $this->prefix($crawler);
        $this->browser->request('POST', '/admin/guide/new', [$prefix => ['title' => 'Fresh', 'status' => 'published', '_token' => $form[$prefix . '[_token]']->getValue()]]);
        $this->assertNull($this->em()->getRepository(Guide::class)->findOneBy(['title' => 'Fresh', 'status' => 'published']));
        $this->browser->request('GET', '/admin/guide/new');
        $this->browser->submitForm('Save', [$prefix . '[title]' => 'Fresh']);
        $this->assertSame('draft', $this->guide($this->id('Fresh'))->getStatus()->value);
    }

    public function testEachLanguageHasItsOwnState(): void
    {
        $id = $this->id('Published guide');
        $this->assertSame([], $this->buttons($id, 'ar'), 'nothing to publish without a text');
        $this->save($id, ['title__ar' => 'دليل']);
        $this->assertSame([], $this->changes(), 'the Arabic page is not online: nothing waits');
        $this->site("/ar/guides/$id", 404);

        $this->press($id, 'submit', 'ar');
        $this->as('reviewer');
        $this->press($id, 'publish', 'ar');
        $this->site("/ar/guides/$id", 200);
        $this->assertStringContainsString('hreflang="ar"', (string) $this->browser->getResponse()->getContent());
        $this->site('/ar/guides', 200);
        $this->assertStringContainsString("/ar/guides/$id", (string) $this->browser->getResponse()->getContent());
        $this->press($id, 'unpublish', 'en');
        $this->site("/en/guides/$id", 404);
        $this->site('/en/guides', 200);
        $this->assertStringNotContainsString("/guides/$id\"", (string) $this->browser->getResponse()->getContent());
        $this->site("/ar/guides/$id", 200);

        $this->as('admin');
        $crawler = $this->browser->request('GET', '/admin/guide?filter[status]=published');
        $this->assertCount(1, $crawler->filter('tbody tr'), 'published in at least one language');
        $this->assertStringContainsString('AR · Published', $crawler->filter('tbody')->text());
        $this->browser->request('GET', '/admin/guide?filter[status]=nonsense');
        $this->assertResponseIsSuccessful();
    }

    public function testAChangeWithoutTheRightWaits(): void
    {
        $id = $this->id('Published guide');
        $this->save($id, ['title' => 'Better title', 'minutes' => '5']);
        $this->assertSame('Published guide', $this->guide($id)->getTitle());
        $this->assertSame(['title' => 'Better title', 'minutes' => '5'], $this->changes()[0]->values);

        // Its author finds it again, and corrects it: still one change.
        $crawler = $this->browser->request('GET', "/admin/guide/$id/edit");
        $this->assertStringContainsString('you proposed', $crawler->filter('.alert-info')->text());
        $this->assertSame('Better title', $crawler->filter('input[name$="[title]"]')->attr('value'));
        $this->save($id, ['title' => 'Best title']);
        $this->assertCount(1, $this->changes());
        $this->assertCount(0, $this->browser->request('GET', '/admin/guide')->filter('#admin-held'), 'only shown to those who may publish');

        $this->as('reviewer');
        $link = $this->browser->request('GET', '/admin/guide')->filter('#admin-held')->closest('section')?->selectLink('Open')->link();
        $this->assertNotNull($link);
        $this->browser->click($link);
        $this->browser->submitForm('Save');
        $this->assertSame('Best title', $this->guide($id)->getTitle());
        $this->assertSame(5, $this->guide($id)->getMinutes());
        $this->assertSame([], $this->changes());
    }

    public function testDiscardingAChange(): void
    {
        $id = $this->id('Published guide');
        $this->save($id, ['title' => 'No']);
        $change = $this->changes()[0]->getId();
        $this->as('reviewer');
        $this->browser->request('GET', '/admin/guide');
        $this->browser->submitForm('Discard');
        $this->assertResponseRedirects('/admin/guide');
        $this->assertSame([], $this->changes());
        $this->browser->request('POST', "/admin/guide/change/$change/discard");
        $this->assertResponseStatusCodeSame(403, 'no token');
    }

    public function testOtherWaysToChangeWhatIsOnlineAreRefused(): void
    {
        $id = $this->id('Published guide');
        $this->inline($id, '9');
        $this->assertResponseStatusCodeSame(422);
        $this->assertStringContainsString('only someone who may publish', (string) $this->browser->getResponse()->getContent());
        $this->assertNull($this->guide($id)->getMinutes());

        $draft = $this->id('Draft guide');
        $this->inline($draft, '9');
        $this->assertResponseIsSuccessful();
        $this->assertSame(9, $this->guide($draft)->getMinutes());

        // An import that updates both guides: only the draft changes.
        $file = (string) tempnam(sys_get_temp_dir(), 'csv');
        file_put_contents($file, "Title;Minutes\nPublished guide;3\nDraft guide;4\n");
        $form = $this->browser->request('GET', '/admin/guide/import')->selectButton('Read the file')->form();
        $form['file']->upload($file);
        $token = $this->browser->submit($form)->filter('input[name="_token"]')->attr('value');
        $settings = ['fields' => ['title' => ['column' => 'Title', 'rules' => ''], 'minutes' => ['column' => 'Minutes', 'rules' => '']], 'mode' => 'update', 'keys' => ['title']];
        $this->browser->request('POST', '/admin/guide/import', ['_token' => $token, '_step' => 'import', 'settings' => $settings]);
        $this->assertResponseIsSuccessful();
        $this->assertNull($this->guide($id)->getMinutes());
        $this->assertSame(4, $this->guide($draft)->getMinutes());

        // A new image cannot wait.
        $image = (string) tempnam(sys_get_temp_dir(), 'img') . '.png';
        file_put_contents($image, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==', true));
        $crawler = $this->browser->request('GET', "/admin/guide/$id/edit");
        $form = $crawler->selectButton('Save')->form();
        $form[$this->prefix($crawler) . '[cover]']->upload($image);
        $this->browser->submit($form);
        $this->assertResponseStatusCodeSame(422);
        $this->assertNull($this->guide($id)->getCover());
    }

    public function testWithoutTheModuleNothingIsAdded(): void
    {
        self::ensureKernelShutdown();
        static::createClient(['environment' => 'test']);
        $routes = static::getContainer()->get('router')->getRouteCollection();
        $this->assertNull($routes->get('ajroud_admin_article_transition'));
        $this->assertFalse(static::getContainer()->has(\AjroudSoftwares\AdminBundle\Publishing\Publications::class));
        $this->assertNotContains('admin_language_state', array_map(static fn ($m): string => $m->getTableName(), $this->em()->getMetadataFactory()->getAllMetadata()));
    }

    public function testExistingTranslationsGetTheStateOfTheirRecord(): void
    {
        $id = $this->id('Published guide');
        $this->save($id, ['title__ar' => 'دليل']);
        $command = new CommandTester((new Application(static::$kernel))->find('admin:publishing:init'));
        $this->assertSame(0, $command->execute(['admin' => 'guide']));
        $this->assertStringContainsString('1 translations', $command->getDisplay());
        $this->site("/ar/guides/$id", 200);
        $command->execute(['admin' => 'guide']);
        $this->assertStringContainsString('0 translations', $command->getDisplay());
        $this->assertSame(1, $command->execute(['admin' => 'article']));
    }
}
