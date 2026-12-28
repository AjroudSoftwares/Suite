<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Tests\Functional;

use AjroudSoftwares\AdminBundle\Editing\Entity\OpenForm;
use Symfony\Component\BrowserKit\Cookie;
use Symfony\Component\DomCrawler\Crawler;

/** Two people on the same guide, and text that was not saved. */
final class EditingTest extends PublishingTestCase
{
    private int $guide;
    private string $user = '';
    /** @var array<string, list<Cookie>> each person has their own browser */
    private array $cookies = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->guide = $this->id('Draft guide');
    }

    public function testChangesOfDifferentFieldsAreBothKept(): void
    {
        $mine = $this->open('writer');
        $this->as('reviewer');
        $this->save($this->guide, ['minutes' => '9']);

        $this->submit('writer', $mine, ['entity[title]' => 'My title']);
        $this->assertResponseRedirects();
        $guide = $this->guide($this->guide);
        $this->assertSame(['My title', 9], [$guide->getTitle(), $guide->getMinutes()]);
    }

    public function testAFieldBothChangedIsNotOverwrittenSilently(): void
    {
        $mine = $this->open('writer');
        $this->as('reviewer');
        $this->save($this->guide, ['title' => 'Their title']);

        $this->submit('writer', $mine, ['entity[title]' => 'My title']);
        $this->assertResponseStatusCodeSame(422);
        $this->assertSelectorTextContains('.alert-warning strong', 'reviewer changed these fields');
        $this->assertSelectorTextSame('.alert-warning li', 'Title');
        $this->assertInputValueSame('entity[title]', 'My title');
        $this->assertSame('Their title', $this->guide($this->guide)->getTitle());

        $this->browser->submitForm('Save');
        $this->assertResponseRedirects();
        $this->assertSame('My title', $this->guide($this->guide)->getTitle(), 'saving again replaces theirs');
    }

    public function testUnsavedTextIsKeptForItsAuthorOnly(): void
    {
        $page = $this->open('writer');
        $answer = $this->beat($page, ['entity' => ['title' => 'Half a ti', 'title__ar' => 'نصف', 'unknown' => 'x']]);
        $this->assertIsArray($answer);
        $this->assertIsString($answer['saved'], 'when it was kept, written like the other dates of the admin');
        $this->assertStringContainsString(date('Y'), $answer['saved']);
        $this->assertSame([], $answer['others']);
        $this->assertSame('Draft guide', $this->guide($this->guide)->getTitle(), 'the record does not move');
        $kept = $this->em()->getRepository(OpenForm::class)->findOneBy([])?->values;
        $this->assertSame('Half a ti', $kept['title'] ?? null);
        $this->assertArrayNotHasKey('unknown', $kept ?? []);

        $this->open('reviewer');
        $this->assertSelectorNotExists('[name="discard"]');
        $this->open('writer');
        $this->browser->clickLink('Bring it back');
        $this->assertInputValueSame('entity[title]', 'Half a ti');
        $this->assertInputValueSame('entity[title__ar]', 'نصف');
        $this->browser->submitForm('Save');
        $this->assertSame('Half a ti', $this->guide($this->guide)->getTitle());
        $this->assertSame([], $this->em()->getRepository(OpenForm::class)->findAll());
    }

    public function testRestoredTextStillMeetsWhatOthersDidMeanwhile(): void
    {
        $page = $this->open('writer');
        $this->beat($page, ['entity' => ['title' => 'Mine', 'body' => 'Text of Draft guide.'], '_version' => (string) $page->filter('[name="_version"]')->attr('value')]);
        $this->as('reviewer');
        $this->save($this->guide, ['title' => 'Theirs']);
        $this->as('writer');
        $this->browser->request('GET', "/admin/guide/{$this->guide}/edit?unsaved=1");
        $this->browser->submitForm('Save');
        $this->assertResponseStatusCodeSame(422);
        $this->assertSame('Theirs', $this->guide($this->guide)->getTitle());
    }

    public function testWhoElseIsHere(): void
    {
        $page = $this->open('writer');
        $this->beat($page);
        $theirs = $this->open('reviewer');
        $this->assertSelectorTextSame('[data-admin-others]', 'writer has this open too.');
        $this->assertSame(['writer'], $this->beat($theirs)['others']);

        $this->as('writer');
        $this->post($page, ['left' => '1']);
        $this->assertResponseStatusCodeSame(204);
        $this->as('reviewer');
        $this->assertSame([], $this->beat($theirs)['others']);
    }

    public function testDiscardNewRecordsAndRights(): void
    {
        $this->as('writer');
        $page = $this->browser->request('GET', '/admin/guide/new');
        $this->assertSame('/admin/guide/new/editing', $page->filter('[data-admin-editing]')->attr('data-admin-editing'));
        $this->beat($page, ['entity' => ['title' => 'An idea']]);
        $this->browser->request('GET', '/admin/guide/new');
        $this->browser->submitForm('Discard');
        $this->assertResponseRedirects('/admin/guide/new');
        $this->assertSame([], $this->em()->getRepository(OpenForm::class)->findAll());

        $url = "/admin/guide/{$this->guide}/editing";
        $this->browser->request('POST', $url, ['entity' => ['title' => 'x']]);
        $this->assertResponseStatusCodeSame(403, 'no token');
        $this->as('reader');
        $this->browser->request('POST', $url);
        $this->assertResponseStatusCodeSame(403);
    }

    public function testDeletingARecordForgetsIt(): void
    {
        $this->beat($this->open('writer'), ['entity' => ['title' => 'x']]);
        $manager = $this->em();
        $manager->remove($this->guide($this->guide));
        $manager->flush();
        $this->assertSame([], $manager->getRepository(OpenForm::class)->findAll());
    }

    protected function as(string $user): void
    {
        $jar = $this->browser->getCookieJar();
        $this->cookies[$this->user] = array_values($jar->all());
        $jar->clear();
        array_map($jar->set(...), $this->cookies[$user] ?? []);
        $this->user = $user;
        parent::as($user);
    }

    private function open(string $user): Crawler
    {
        $this->as($user);
        $page = $this->browser->request('GET', "/admin/guide/{$this->guide}/edit");
        $this->assertResponseIsSuccessful();

        return $page;
    }

    /** @param array<string, string> $values */
    private function submit(string $user, Crawler $page, array $values): void
    {
        $this->as($user);
        $this->browser->submit($page->selectButton('Save')->form($values));
    }

    /**
     * What admin.js sends every 30 seconds, and after typing.
     *
     * @param array<string, mixed> $values
     *
     * @return array{saved: bool, others: list<string>}
     */
    private function beat(Crawler $page, array $values = []): array
    {
        $this->post($page, $values);
        $this->assertResponseIsSuccessful();
        /** @var array{saved: bool, others: list<string>} $answer */
        $answer = json_decode((string) $this->browser->getResponse()->getContent(), true);

        return $answer;
    }

    /** @param array<string, mixed> $values */
    private function post(Crawler $page, array $values): void
    {
        $box = $page->filter('[data-admin-editing]');
        $this->browser->request('POST', (string) $box->attr('data-admin-editing'), $values + ['_token' => $box->attr('data-token')]);
    }
}
