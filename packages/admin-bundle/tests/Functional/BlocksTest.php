<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Tests\Functional;

use AjroudSoftwares\AdminBundle\Block\Blocks;

/** Content blocks: cleaned when saved, shown with their templates on the site and in the admin. */
final class BlocksTest extends PublishingTestCase
{
    public function testSaveAndShow(): void
    {
        $id = $this->id('Published guide');
        $this->as('reviewer');
        $this->save($id, ['extras' => json_encode([
            ['type' => 'quote', 'text' => "One\nTwo <b>", 'author' => 'Someone', 'unknown' => 'x'],
            ['type' => 'callout', 'kind' => 'evil"', 'title' => 'Careful'],
            ['type' => 'callout', 'kind' => 'tip'],
            ['type' => 'text', 'html' => '<p onclick="x()">Rich</p><script>x</script>'],
            ['type' => 'reference', 'title' => 'More', 'url' => 'https://example.com/more'],
            ['type' => 'steps', 'items' => "First\n\nSecond"],
        ], \JSON_THROW_ON_ERROR)]);
        $this->assertSame([
            ['type' => 'quote', 'text' => "One\nTwo <b>", 'author' => 'Someone'],
            ['type' => 'callout', 'kind' => 'note', 'title' => 'Careful'],
            ['type' => 'text', 'html' => '<p>Rich</p>'],
            ['type' => 'reference', 'title' => 'More', 'url' => 'https://example.com/more'],
            ['type' => 'steps', 'items' => "First\n\nSecond"],
        ], Blocks::read($this->guide($id)->getExtras()));

        foreach (["/en/guides/$id", "/admin/guide/$id"] as $page) {
            $this->browser->request('GET', $page);
            $this->assertSelectorTextContains('.block-quote blockquote', 'Two <b>');
            $this->assertSelectorTextContains('.block-callout-note', 'Careful');
            $this->assertSelectorExists('.block-reference a[href="https://example.com/more"]');
            $this->assertSelectorCount(2, '.block-steps li');
        }
    }

    public function testRefused(): void
    {
        $id = $this->id('Draft guide');
        foreach (['not json', '{"type":"quote"}', '[{"type":"video"}]', '[{"type":"reference","url":"javascript:alert(1)"}]', '[{"type":"reference","url":"//evil.example"}]'] as $value) {
            $prefix = $this->prefix($this->browser->request('GET', "/admin/guide/$id/edit"));
            $this->browser->submitForm('Save', [$prefix . '[extras]' => $value]);
            $this->assertResponseStatusCodeSame(422, $value);
        }
        $this->save($id, ['extras' => '[{"type":"quote","text":" "}]']);
        $this->assertNull($this->guide($id)->getExtras(), 'empty blocks are not kept');
    }

    public function testStoredBlocksAreEscapedAndUnknownTypesSkipped(): void
    {
        $id = $this->id('Published guide');
        $guide = $this->guide($id);
        $guide->setExtras('[{"type":"../x"},{"type":"gone","text":"x"},{"type":"reference","title":"T","url":"javascript:x"},{"type":"text","html":"<img src=x onerror=x>"},7]');
        $this->em()->flush();
        $this->browser->request('GET', "/en/guides/$id");
        $this->assertResponseIsSuccessful();
        $html = (string) $this->browser->getResponse()->getContent();
        $this->assertStringNotContainsString('javascript:', $html);
        $this->assertStringNotContainsString('onerror', $html);
        $this->assertSelectorTextSame('.block-reference .block-title', 'T');
    }
}
