<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Tests\Functional;

use AjroudSoftwares\AdminBundle\Publishing\Entity\LanguageState;
use AjroudSoftwares\AdminBundle\Publishing\Entity\Revision;
use AjroudSoftwares\AdminBundle\Publishing\Revisions;
use Symfony\Component\DomCrawler\Crawler;

/** The history of a guide: 20 versions are kept (GuideAdmin). */
final class RevisionsTest extends PublishingTestCase
{
    public function testEveryChangeAddsAVersion(): void
    {
        $id = $this->id('Draft guide');
        $this->save($id, ['title' => 'Second title', 'title__ar' => 'عنوان']);
        $this->assertSame(['outside', 'update'], $this->events($id), 'the version found first, then the change');
        $this->save($id, []);
        $this->assertCount(2, $this->revisions($id), 'nothing changed: no version');
        $this->inline($id, '7');
        $this->press($id, 'submit');
        $this->press($id, 'submit', 'ar');
        $this->assertSame(['outside', 'update', 'update', 'transition', 'transition'], $this->events($id));
        $change = $this->revisions($id)[1];
        $this->assertSame('writer', $change->username);
        $this->assertNull($change->app);
        $this->assertSame(['title', 'title__ar'], $change->changed);
        $this->assertSame('submit:ar', $this->revisions($id)[4]->note);
        $this->assertNull($this->revisions($id)[0]->username, 'nobody is blamed for what was there');
    }

    public function testComparison(): void
    {
        $id = $this->id('Draft guide');
        $this->save($id, ['title' => 'Draft handbook', 'body' => '<p>Text of the handbook.</p>']);
        $page = $this->history($id);
        $this->assertCount(2, $page->filter('.list-group-item'));
        $this->assertStringContainsString('Changed: Title, Body', $page->filter('.list-group-item.active')->text());
        $this->assertSame(['guide', 'Draft', 'guide.'], $page->filter('.admin-diff del')->extract(['_text']));
        $this->assertSame(['handbook', 'the', 'handbook.'], $page->filter('.admin-diff ins')->extract(['_text']));

        $this->save($id, ['title' => 'Third']);
        $first = $this->revisions($id)[0]->getId();
        $page = $this->history($id, "revision=$first&with=current");
        $this->assertSame('Third', $page->filter('.admin-diff ins')->first()->text());
        $this->browser->request('GET', "/admin/guide/$id/history?revision=999999");
        $this->assertResponseStatusCodeSame(404);
        $this->as('reader');
        $this->browser->request('GET', "/admin/guide/$id/history");
        $this->assertResponseStatusCodeSame(403);
    }

    public function testRestoring(): void
    {
        $id = $this->id('Published guide');
        $this->as('reviewer');
        $this->save($id, ['title' => 'Worse', 'title__ar' => 'أسوأ', 'minutes' => '3']);
        $link = $this->history($id, 'revision=' . $this->revisions($id)[0]->getId())->selectLink('Restore…')->link();
        $form = $this->browser->click($link);
        $this->assertStringContainsString('Save to bring it back', $form->filter('.alert-info')->text());
        $this->assertSame('Worse', $this->guide($id)->getTitle(), 'opening changes nothing');
        $this->browser->submitForm('Save');
        $guide = $this->guide($id);
        $this->assertSame('Published guide', $guide->getTitle());
        $this->assertNull($guide->getMinutes());
        $this->assertSame('published', $guide->getStatus()->value);
        $this->assertSame(['outside', 'update', 'restore'], $this->events($id));
        $this->assertSame([], array_filter($this->revisions($id)[2]->snapshot, static fn (mixed $v, string $k): bool => str_ends_with($k, '__ar') && $v !== null, \ARRAY_FILTER_USE_BOTH));

        // Without the right to publish, the old version waits like any other change.
        $this->as('writer');
        $this->browser->request('GET', "/admin/guide/$id/edit?revision=" . $this->revisions($id)[1]->getId());
        $this->browser->submitForm('Save');
        $this->assertSame('Published guide', $this->guide($id)->getTitle());
        $this->assertCount(1, $this->changes());
        $this->as('reviewer');
        $this->browser->click($this->browser->request('GET', "/admin/guide/$id")->selectLink('Open')->link());
        $this->browser->submitForm('Save');
        $last = $this->revisions($id)[3];
        $this->assertSame(['proposed', 'reviewer', 'writer'], [$last->event, $last->username, $last->note]);
    }

    public function testOldImagesAreKeptAsLongAsAVersionNeedsThem(): void
    {
        $id = $this->id('Draft guide');
        $this->upload($id);
        $first = (string) $this->guide($id)->getCover();
        $this->upload($id);
        $this->em()->getConnection()->executeStatement('DELETE FROM admin_media'); // the library would keep them too
        $this->assertFileExists($this->path($first), 'the version before needs it');

        $this->browser->request('GET', "/admin/guide/$id/edit?revision=" . $this->revisions($id)[1]->getId());
        $this->browser->submitForm('Save');
        $this->assertSame($first, $this->guide($id)->getCover());

        $files = array_unique(array_filter(array_map(static fn (Revision $r): ?string => $r->snapshot['cover'] ?? null, $this->revisions($id))));
        $this->assertCount(2, $files);
        $this->em()->getConnection()->insert('admin_language_state', ['entity' => \App\Entity\Guide::class, 'record' => (string) $id, 'locale' => 'ar', 'place' => 'draft']);
        $this->as('admin');
        $this->browser->request('GET', "/admin/guide/$id/delete");
        $this->browser->submitForm('Delete');
        $this->assertSame([], $this->revisions($id), 'the history goes with the record');
        $this->assertSame([], $this->em()->getRepository(LanguageState::class)->findAll());
        foreach ($files as $file) {
            $this->assertFileDoesNotExist($this->path($file));
        }
    }

    public function testChangesOutsideTheAdminAndTheLimit(): void
    {
        $id = $this->id('Draft guide');
        $this->save($id, ['title' => 'By a person']);
        $this->guide($id)->setTitle('By a script');
        $this->em()->flush();
        $this->save($id, ['minutes' => '1']);
        $this->assertSame(['outside', 'update', 'outside', 'update'], $this->events($id));
        $this->assertSame(['title'], $this->revisions($id)[2]->changed);
        $this->assertSame(['minutes'], $this->revisions($id)[3]->changed);

        $revisions = static::getContainer()->get(Revisions::class);
        \assert($revisions instanceof Revisions);
        for ($i = 2; $i < 25; ++$i) {
            $guide = $this->guide($id)->setMinutes($i);
            $this->em()->flush();
            $revisions->record($guide, 'Nightly job');
        }
        $this->assertCount(20, $this->revisions($id));
        $this->assertStringContainsString('Nightly job: Minutes', $this->history($id)->filter('.list-group-item.active')->text());
        $this->expectExceptionMessage('$config->revisions()');
        $revisions->record(new \App\Entity\Article());
    }

    private function upload(int $id): void
    {
        $image = tempnam(sys_get_temp_dir(), 'img') . '.png';
        file_put_contents($image, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==', true));
        $crawler = $this->browser->request('GET', "/admin/guide/$id/edit");
        $form = $crawler->selectButton('Save')->form();
        $form[$this->prefix($crawler) . '[cover]']->upload($image);
        $this->browser->submit($form);
        $this->assertResponseRedirects();
        unlink($image);
    }

    private function path(string $file): string
    {
        return \dirname(__DIR__) . '/App/public/' . $file;
    }

    private function history(int $id, string $query = ''): Crawler
    {
        $crawler = $this->browser->request('GET', "/admin/guide/$id/history?$query");
        $this->assertResponseIsSuccessful();

        return $crawler;
    }

    /** @return list<Revision> oldest first */
    private function revisions(int $id): array
    {
        $this->em()->clear();

        return $this->em()->getRepository(Revision::class)->findBy(['admin' => 'guide', 'record' => (string) $id], ['id' => 'ASC']);
    }

    /** @return list<string> */
    private function events(int $id): array
    {
        return array_map(static fn (Revision $r): string => $r->event, $this->revisions($id));
    }
}
