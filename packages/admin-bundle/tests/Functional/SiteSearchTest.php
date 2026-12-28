<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Tests\Functional;

use AjroudSoftwares\AdminBundle\Tests\App\FakeMeilisearch;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;

final class SiteSearchTest extends PublishingTestCase
{
    protected function setUp(): void
    {
        FakeMeilisearch::reset();
        parent::setUp();
    }

    public function testOnlyWhatIsPublishedIsFound(): void
    {
        $this->command('admin:search:index');
        $id = $this->id('Published guide');
        $this->assertSame([(string) $id], array_map(strval(...), array_keys(FakeMeilisearch::$indexes['guide_en'])));
        $this->assertSame(['title', 'body', 'extras'], FakeMeilisearch::$settings['guide_en']['searchableAttributes'] ?? null);
        $this->assertSame(['Authorization: Bearer test-key'], FakeMeilisearch::$authorizations);
        $this->assertSame(['Published guide'], $this->found('en', 'PUBLISHED'));
        $this->assertSelectorTextSame('li mark', 'Published');
        $this->assertSame([], $this->found('en', 'draft'));

        // Published in the admin, then changed, then taken offline.
        $draft = $this->id('Draft guide');
        $this->as('admin');
        $this->press($draft, 'submit', 'en');
        $this->assertSame([], $this->found('en', 'draft'));
        $this->press($draft, 'approve', 'en');
        $this->press($draft, 'publish', 'en');
        $this->assertSame(['Draft guide'], $this->found('en', 'draft'));
        $this->assertSame([], $this->found('ar', 'draft'), 'Arabic is not published.');
        $this->em()->getRepository(\App\Entity\Guide::class)->find($draft)?->setTitle('A <b>new</b> name');
        $this->em()->flush();
        $this->command('admin:search:sync');
        $this->assertSame(['A <b>new</b> name'], $this->found('en', 'new'));
        $this->assertStringContainsString('A &lt;b&gt;<mark>new</mark>&lt;/b&gt; name', (string) $this->browser->getResponse()->getContent());

        // The engine is down: saving works, what is no longer public is not shown, and the change waits.
        FakeMeilisearch::$isDown = true;
        $this->press($draft, 'unpublish', 'en');
        $this->browser->request('GET', '/en/search?q=new');
        $this->assertSelectorTextContains('p', 'not available');
        FakeMeilisearch::$isDown = false;
        $this->assertArrayHasKey($draft, FakeMeilisearch::$indexes['guide_en']);
        $this->assertSame([], $this->found('en', 'new'));
        $this->command('admin:search:sync');
        $this->assertArrayNotHasKey($draft, FakeMeilisearch::$indexes['guide_en']);
        $this->assertStringContainsString('0 records sent', $this->command('admin:search:sync'));
    }

    public function testInvisibleCharactersDoNotHideWords(): void
    {
        $this->em()->getRepository(\App\Entity\Guide::class)->find($this->id('Published guide'))?->setTitle("\u{200F}One\u{200E} two\u{202F}three\u{200B}four\u{A0} five");
        $this->em()->flush();
        $this->command('admin:search:index');
        $this->assertSame(['One two three four five'], array_column(FakeMeilisearch::$indexes['guide_en'], 'title'));
        $this->assertCount(1, $this->found('en', urlencode("two\u{200F}")));
    }

    public function testADeletedRecordLeavesTheEngine(): void
    {
        $this->command('admin:search:index');
        $id = $this->id('Published guide');
        $this->as('admin');
        $this->browser->request('GET', "/admin/guide/$id/delete");
        $this->browser->submitForm('Delete');
        $this->assertSame([], FakeMeilisearch::$indexes['guide_en']);
    }

    /** @return list<string> */
    private function found(string $locale, string $text): array
    {
        $page = $this->browser->request('GET', "/$locale/search?q=$text");
        $this->assertResponseIsSuccessful();

        return $page->filter('li a')->extract(['_text']);
    }

    private function command(string $name): string
    {
        $command = new CommandTester(new Application(static::$kernel ?? self::fail())->find($name));
        $this->assertSame(0, $command->execute([]), $command->getDisplay());

        return $command->getDisplay();
    }
}
