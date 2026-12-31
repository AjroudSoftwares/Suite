<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Tests\Functional;

use AjroudSoftwares\AdminBundle\Publishing\Entity\PlannedTransition;
use AjroudSoftwares\AdminBundle\Publishing\Entity\Revision;

/** What was approved or planned is what goes online: a change by someone who may not publish needs a new approval. */
final class ApprovalTest extends PublishingTestCase
{
    public function testAnApprovedAndPlannedGuideGoesBackToReview(): void
    {
        $id = $this->approved();
        $this->plan($id, 'publish', '+1 hour');

        $this->as('writer');
        $this->save($id, ['body' => 'Not what was approved']);
        $message = $this->follow();
        $this->assertSame('in_review', $this->guide($id)->getStatus()->value);
        $this->assertStringContainsString('goes back to review', $message);
        $this->passes('publish');
        $this->assertSame(0, $this->runDue());
        $this->site("/en/guides/$id", 404);

        // The reviewer sees why, approves again, and the note goes away.
        $this->as('reviewer');
        $this->browser->request('GET', "/admin/guide/$id");
        $this->assertSelectorTextContains('[aria-labelledby="admin-publishing"]', 'writer changed this on');
        $this->assertSelectorTextContains('[aria-labelledby="admin-schedule"] .text-danger', 'Cancelled: writer changed');
        $this->press($id, 'approve');
        $this->browser->followRedirect();
        $this->assertSelectorTextNotContains('[aria-labelledby="admin-publishing"]', 'writer changed this on');
        $this->press($id, 'publish');
        $this->assertSame([], $this->planned());
    }

    public function testAPlannedDraftGoesToReview(): void
    {
        $id = $this->id('Draft guide');
        $this->as('reviewer');
        $this->plan($id, 'publish', '+1 hour');
        $this->as('writer');
        $this->save($id, ['title' => 'Something else']);
        $this->assertSame('in_review', $this->guide($id)->getStatus()->value);
        $this->assertSame(['cancelled'], $this->plans());
    }

    public function testThoseWhoMayPublishKeepTheApproval(): void
    {
        $id = $this->approved();
        $this->plan($id, 'publish', '+1 hour');
        $this->save($id, ['body' => 'Corrected by the reviewer']);
        $this->assertSame('approved', $this->guide($id)->getStatus()->value);
        $this->passes('publish');
        $this->assertSame(1, $this->runDue());
        $this->site("/en/guides/$id", 200);
    }

    public function testSavingWithoutAChangeKeepsTheApproval(): void
    {
        $id = $this->approved();
        $this->plan($id, 'publish', '+1 hour');
        $this->as('writer');
        $this->save($id, []);
        $this->assertSame('approved', $this->guide($id)->getStatus()->value);
        $this->assertSame(['waiting'], $this->plans());
    }

    public function testEachLanguageHasItsOwnApproval(): void
    {
        $id = $this->approved(['title__ar' => 'دليل']);
        $this->press($id, 'approve', 'ar');
        $this->plan($id, 'publish', '+1 hour');
        $this->plan($id, 'publish', '+1 hour', 'ar');

        $this->as('writer');
        $this->save($id, ['title__ar' => 'دليل آخر']);
        $this->assertSame(['en' => 'approved', 'ar' => 'in_review'], $this->places($id));
        $this->assertSame(['waiting', 'cancelled'], $this->plans());

        // The Arabic page shows the main text where its own is missing, here the body.
        $this->as('reviewer');
        $this->press($id, 'approve', 'ar');
        $this->as('writer');
        $this->save($id, ['title' => 'Only the English page shows this']);
        $this->assertSame(['en' => 'in_review', 'ar' => 'approved'], $this->places($id));
        $this->save($id, ['body' => 'Both pages show this']);
        $this->assertSame(['en' => 'in_review', 'ar' => 'in_review'], $this->places($id));
    }

    public function testAPlanToTakeSomethingOfflineStays(): void
    {
        $id = $this->id('Published guide');
        $this->as('reviewer');
        $this->plan($id, 'unpublish', '+1 hour');
        $this->as('writer');
        $this->save($id, ['title__ar' => 'دليل']);
        $this->save($id, ['title' => 'Waits']);
        $this->assertCount(1, $this->changes());
        $this->assertSame(['waiting'], $this->plans());
    }

    public function testTheListAnImportAnImageAndASourceAreChangesToo(): void
    {
        $id = $this->approved();
        $this->as('writer');
        $this->inline($id, '9');
        $this->approveAgain($id, 'quick edit');

        $file = (string) tempnam(sys_get_temp_dir(), 'csv');
        file_put_contents($file, "Title;Minutes\nDraft guide;4\n");
        $form = $this->browser->request('GET', '/admin/guide/import')->selectButton('Read the file')->form();
        $form['file']->upload($file);
        $token = $this->browser->submit($form)->filter('input[name="_token"]')->attr('value');
        $settings = ['fields' => ['title' => ['column' => 'Title', 'rules' => ''], 'minutes' => ['column' => 'Minutes', 'rules' => '']], 'mode' => 'update', 'keys' => ['title']];
        $this->browser->request('POST', '/admin/guide/import', ['_token' => $token, '_step' => 'check', 'settings' => $settings]);
        $this->assertSame('approved', $this->guide($id)->getStatus()->value, 'checking a file changes nothing');
        $this->browser->request('POST', '/admin/guide/import', ['_token' => $token, '_step' => 'import', 'settings' => $settings]);
        $this->assertSame(4, $this->guide($id)->getMinutes());
        $this->approveAgain($id, 'import');

        $image = (string) tempnam(sys_get_temp_dir(), 'img') . '.png';
        file_put_contents($image, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==', true));
        $crawler = $this->browser->request('GET', "/admin/guide/$id/edit");
        $form = $crawler->selectButton('Save')->form();
        $form[$this->prefix($crawler) . '[cover]']->upload($image);
        $this->browser->submit($form);
        $this->approveAgain($id, 'image');

        $this->browser->request('GET', "/admin/guide/$id/source");
        $this->browser->submitForm('Save', ['source[title]' => 'A book']);
        $this->approveAgain($id, 'new source');
        $this->browser->request('GET', "/admin/guide/$id/source/1");
        $this->browser->submitForm('Delete');
        $this->approveAgain($id, 'deleted source');
    }

    public function testRestoringAnOldImageIsAChange(): void
    {
        $id = $this->id('Draft guide');
        $this->guide($id)->setCover('old.png');
        $this->em()->flush();
        $this->save($id, ['title' => 'First version']);
        $first = $this->em()->getRepository(Revision::class)->findOneBy(['event' => 'update'], ['id' => 'DESC'])?->getId();
        $this->guide($id)->setCover('new.png');
        $this->em()->flush();
        $this->press($id, 'submit');
        $this->as('reviewer');
        $this->press($id, 'approve');

        $this->as('writer');
        $this->browser->request('GET', "/admin/guide/$id/edit?revision=$first");
        $this->browser->submitForm('Save');
        $this->assertSame('old.png', $this->guide($id)->getCover());
        $this->assertSame('in_review', $this->guide($id)->getStatus()->value);
    }

    /** @param array<string, string> $values saved by the writer before the review, with an Arabic text */
    private function approved(array $values = []): int
    {
        $id = $this->id('Draft guide');
        if ($values !== []) {
            $this->save($id, $values);
            $this->press($id, 'submit', 'ar');
        }
        $this->press($id, 'submit');
        $this->as('reviewer');
        $this->press($id, 'approve');

        return $id;
    }

    private function approveAgain(int $id, string $change): void
    {
        $this->assertSame('in_review', $this->guide($id)->getStatus()->value, $change);
        $this->as('reviewer');
        $this->press($id, 'approve');
        $this->as('writer');
    }

    /** @return list<string> states of what is or was planned, in the order it was planned */
    private function plans(): array
    {
        $plans = array_filter($this->planned(), static fn (PlannedTransition $p): bool => $p->state !== 'returned');
        usort($plans, static fn (PlannedTransition $a, PlannedTransition $b): int => $a->getId() <=> $b->getId());

        return array_column($plans, 'state');
    }

    /** @return array{en: string, ar: string} */
    private function places(int $id): array
    {
        $arabic = $this->em()->getConnection()->fetchOne("SELECT place FROM admin_language_state WHERE record = ? AND locale = 'ar'", [(string) $id]);
        \assert(\is_string($arabic));

        return ['en' => $this->guide($id)->getStatus()->value, 'ar' => $arabic];
    }
}
