<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Tests\Functional;

use AjroudSoftwares\AdminBundle\Moderation\ModerationStatus;
use App\Entity\GuideComment;

/** Comments of visitors wait, and the site shows the approved ones only. */
final class ModerationTest extends PublishingTestCase
{
    public function testFromTheVisitorToTheSite(): void
    {
        $guide = $this->id('Published guide');
        foreach ([['Ann', 'First <b>!</b>', ''], ['Bot', 'Buy', 'https://spam.example'], ['Sam', 'Second', ''], ['Eve', 'Third', '']] as [$author, $text, $website]) {
            $this->browser->request('GET', "/en/guides/$guide");
            $this->browser->submitForm('Send', ['author' => $author, 'text' => $text, 'website' => $website]);
            $this->assertResponseRedirects();
        }
        $this->browser->request('GET', "/en/guides/$guide");
        $this->assertSelectorNotExists('.comment', 'nothing is public yet');
        $this->assertSame(['pending', 'spam', 'pending', 'pending'], $this->statuses());

        $this->as('admin');
        $this->browser->request('GET', '/admin/guide-comment?filter[status]=pending');
        $this->assertSelectorTextSame('.nav-pills .active', 'Pending 3');
        $this->assertSelectorCount(1, '.admin-sidebar .admin-nav-link.active', 'not "guide" too, whose name starts the same');
        $this->assertSelectorCount(3, 'tbody tr');
        $this->assertSelectorNotExists('a[href="/admin/guide-comment/new"]');

        $this->approve(1);
        $this->batch('approve-selected', 'Approve', 3);
        $this->batch('spam-selected', 'Spam', 4);
        $this->assertSame(['approved', 'spam', 'approved', 'spam'], $this->statuses());
        $this->browser->request('GET', "/en/guides/$guide");
        $this->assertSelectorCount(2, '.comment');
        $this->assertSelectorTextContains('.comment', 'First <b>!</b>');

        $this->batch('unmoderate-selected', 'Back to pending', 1);
        $this->browser->request('GET', "/en/guides/$guide");
        $this->assertSelectorCount(1, '.comment');
        $this->browser->request('GET', '/admin/guide');
        $this->assertSelectorNotExists('.nav-pills', 'only for moderated admins');
    }

    private function approve(int $id): void
    {
        $button = $this->browser->request('GET', '/admin/guide-comment')->filter(\sprintf('button[formaction^="/admin/guide-comment/action/approve?id=%d"]', $id));
        $this->browser->request('POST', (string) $button->attr('formaction'), ['_token' => $button->attr('value')]);
        $this->browser->followRedirect();
        $this->assertSelectorTextContains('.admin-toast', 'Approved: 1.');
    }

    private function batch(string $action, string $button, int $id): void
    {
        $this->browser->request('POST', "/admin/guide-comment/action/$action", ['ids' => [(string) $id], 'back' => '/admin/guide-comment']);
        $this->browser->submitForm($button);
        $this->assertResponseRedirects('/admin/guide-comment');
    }

    /** @return list<string> */
    private function statuses(): array
    {
        $this->em()->clear();

        return array_map(static fn (GuideComment $comment): string => $comment->getModerationStatus()->value, $this->em()->getRepository(GuideComment::class)->findBy([], ['id' => 'ASC']));
    }
}
