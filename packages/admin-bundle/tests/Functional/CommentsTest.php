<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Tests\Functional;

use AjroudSoftwares\AdminBundle\Comment\Entity\Comment;

/** The team comments on a guide, one of its fields or a passage. */
final class CommentsTest extends PublishingTestCase
{
    public function testCommentAnswerResolveAndDelete(): void
    {
        $id = $this->id('Draft guide');
        $this->as('reviewer');
        $this->comment($id, ['text' => 'Which <b>century</b>?', 'field' => 'body__ar', 'passage' => 'نص قديم']);
        $this->assertSelectorTextContains('.admin-comment', 'reviewer');
        $this->assertSelectorTextContains('.admin-comment', 'Body (AR)');
        $this->assertSelectorTextSame('.admin-comment [data-passage="body__ar"]', 'نص قديم');
        $this->assertSelectorTextContains('.admin-comment', 'Which <b>century</b>?');
        $this->assertSelectorExists('dd[data-comment-field="body__ar"]');

        $this->as('writer');
        $this->browser->request('GET', "/admin/guide/$id/edit");
        $this->assertSelectorTextContains('details.alert', 'One open comment');
        $first = $this->comments()[0];
        $this->comment($id, ['comment' => $first->getId(), 'text' => 'The twelfth.', 'field' => 'title']);
        $this->assertSelectorTextContains('.admin-comment', 'The twelfth.');
        $this->assertSame([$first->getId(), null], [$this->comments()[1]->thread, $this->comments()[1]->field]);

        $this->comment($id, ['comment' => $first->getId(), 'do' => 'delete'], 403);
        $this->comment($id, ['comment' => $first->getId(), 'do' => 'resolve']);
        $this->assertSelectorTextContains('details.admin-comment summary', 'Resolved by writer');
        $this->browser->request('GET', "/admin/guide/$id/edit");
        $this->assertSelectorNotExists('details.alert');
        $this->comment($id, ['comment' => $first->getId(), 'do' => 'reopen']);
        $this->assertSelectorExists('div.admin-comment');

        $this->as('reviewer');
        $this->comment($id, ['comment' => $first->getId(), 'do' => 'delete']);
        $this->assertSame([], $this->comments());
    }

    public function testRefusedAndDeletedWithTheRecord(): void
    {
        $id = $this->id('Draft guide');
        $this->comment($id, ['text' => ' '], 400);
        $this->comment($id, ['text' => 'x', 'field' => 'password'], 400);
        $this->comment($id, ['text' => 'x', 'comment' => 999], 404);
        $token = $this->token($id);
        $this->browser->request('POST', '/admin/article/1/comments', ['_token' => $token, 'text' => 'x']);
        $this->assertResponseStatusCodeSame(404, 'no comments in this admin');
        $this->browser->request('POST', "/admin/guide/$id/comments", ['text' => 'x']);
        $this->assertResponseStatusCodeSame(403, 'no token');
        $this->as('reader');
        $this->browser->request('GET', "/admin/guide/$id");
        $this->assertSelectorNotExists('#admin-comments', 'someone who only looks does not read them');
        $this->browser->request('POST', "/admin/guide/$id/comments", ['_token' => $token, 'text' => 'x']);
        $this->assertResponseStatusCodeSame(403);

        $this->as('writer');
        $this->comment($id, ['text' => 'x']);
        $manager = $this->em();
        $manager->remove($this->guide($id));
        $manager->flush();
        $this->assertSame([], $this->comments());
    }

    /** @param array<string, mixed> $values */
    private function comment(int $id, array $values, int $refused = 0): void
    {
        $this->browser->request('POST', "/admin/guide/$id/comments", ['_token' => $this->token($id)] + $values);
        if ($refused !== 0) {
            $this->assertResponseStatusCodeSame($refused);

            return;
        }
        $this->assertResponseRedirects("/admin/guide/$id#admin-comments");
        $this->browser->followRedirect();
    }

    private function token(int $id): string
    {
        return (string) $this->browser->request('GET', "/admin/guide/$id")->filter('[data-comment-form] [name="_token"]')->attr('value');
    }

    /** @return list<Comment> */
    private function comments(): array
    {
        $this->em()->clear();

        return $this->em()->getRepository(Comment::class)->findBy([], ['id' => 'ASC']);
    }
}
