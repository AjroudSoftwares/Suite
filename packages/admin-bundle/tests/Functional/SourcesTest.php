<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Tests\Functional;

use AjroudSoftwares\AdminBundle\Source\Entity\Source;
use AjroudSoftwares\AdminBundle\Source\Sources;
use App\Entity\GuideStatus;

/** Guides cite their sources, and are not published while one is missing. */
final class SourcesTest extends PublishingTestCase
{
    public function testAddChangeAndDelete(): void
    {
        $id = $this->id('Draft guide');
        $this->add($id, ['title' => 'The Muqaddimah', 'author' => 'Ibn Khaldun', 'date' => '1377', 'url' => 'https://example.com/m']);
        $this->browser->request('GET', "/admin/guide/$id");
        $this->assertSelectorTextContains('[aria-labelledby="admin-sources"] li', '[^1] Ibn Khaldun, The Muqaddimah, 1377');

        $this->browser->request('GET', "/admin/guide/$id/source/1");
        $this->browser->submitForm('Save', ['source[locator]' => 'p. 15']);
        $this->assertSame(['Ibn Khaldun, The Muqaddimah, 1377, p. 15'], $this->sources($id));

        foreach (['source[title]' => '', 'source[url]' => 'javascript:alert(1)'] as $input => $value) {
            $this->browser->request('GET', "/admin/guide/$id/source");
            $this->browser->submitForm('Save', ['source[title]' => 'x', $input => $value]);
            $this->assertResponseStatusCodeSame(422, $input);
        }

        $this->save($id, ['body__ar' => 'نص [^1]']);
        $this->browser->request('GET', "/admin/guide/$id/source/1");
        $this->browser->submitForm('Delete');
        $this->assertResponseStatusCodeSame(422);
        $this->assertSelectorTextContains('.alert, .invalid-feedback', 'Body (AR)');
        $this->save($id, ['body__ar' => 'نص']);
        $this->browser->request('GET', "/admin/guide/$id/source/1");
        $this->browser->submitForm('Delete');
        $this->assertSame([], $this->sources($id));
    }

    public function testNothingIsPublishedWhileASourceIsMissing(): void
    {
        $id = $this->id('Draft guide');
        $this->add($id, ['title' => 'A book']);
        $this->save($id, ['body' => 'True [^1], false [^2] and doubtful [source?].', 'title__ar' => 'دليل', 'body__ar' => 'نص [^1]']);
        $this->as('reviewer');
        $this->press($id, 'publish');
        $message = $this->follow();
        $this->assertStringContainsString('Body cites the source 2, which does not exist.', $message);
        $this->assertStringContainsString('Body still says [source?].', $message);
        $this->assertSame(GuideStatus::Draft, $this->guide($id)->getStatus());

        // The Arabic text has its sources.
        $this->press($id, 'publish', 'ar');
        $this->site("/ar/guides/$id", 200);

        $this->save($id, ['body' => 'True [^1].']);
        $this->press($id, 'publish');
        $this->site("/en/guides/$id", 200);
        $this->assertSelectorTextSame('sup a[href="#source-1"]', '1');
        $this->assertSelectorTextSame('li#source-1', 'A book');

        // Published: a writer no longer changes the sources.
        $this->as('writer');
        $this->browser->request('GET', "/admin/guide/$id/source/1");
        $this->browser->submitForm('Save', ['source[title]' => 'Another book']);
        $this->assertResponseStatusCodeSame(422);
        $this->assertSame(['A book'], $this->sources($id));
    }

    public function testCitationsAreCleaned(): void
    {
        $id = $this->id('Draft guide');
        $this->add($id, ['title' => 'A book']);
        $sources = static::getContainer()->get(Sources::class);
        $this->assertSame(
            '<p>One<sup class="citation"><a href="#source-1">1</a></sup> two three </p>',
            $sources->cite('<p onclick="x()">One[^1] two[^9] three [source?]</p><script>x</script>', $this->guide($id)),
        );
    }

    public function testRightsAndDeletion(): void
    {
        $id = $this->id('Draft guide');
        $this->add($id, ['title' => 'A book']);
        $this->browser->request('GET', '/admin/category/1/source');
        $this->assertResponseStatusCodeSame(403, 'may only look');
        $this->browser->request('GET', '/admin/article/1/source');
        $this->assertResponseStatusCodeSame(404, 'no sources in this admin');
        $this->as('reader');
        $this->browser->request('GET', "/admin/guide/$id/source");
        $this->assertResponseStatusCodeSame(403);

        $manager = $this->em();
        $manager->remove($this->guide($id));
        $manager->flush();
        $manager->clear();
        $this->assertSame([], $manager->getRepository(Source::class)->findAll());
    }

    /** @param array<string, string> $values */
    private function add(int $id, array $values): void
    {
        $this->browser->request('GET', "/admin/guide/$id/source");
        $this->browser->submitForm('Save', array_combine(array_map(static fn (string $name): string => "source[$name]", array_keys($values)), $values));
        $this->assertResponseRedirects("/admin/guide/$id");
    }

    /** @return list<string> */
    private function sources(int $id): array
    {
        return array_map(strval(...), static::getContainer()->get(Sources::class)->of($this->guide($id)));
    }
}
