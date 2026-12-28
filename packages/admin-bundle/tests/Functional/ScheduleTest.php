<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Tests\Functional;

use AjroudSoftwares\AdminBundle\Publishing\Entity\PlannedTransition;
use AjroudSoftwares\AdminBundle\Publishing\Entity\Revision;
use App\Entity\GuideStatus;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;

/** A reviewer plans what goes online, and the command does it. */
final class ScheduleTest extends PublishingTestCase
{
    public function testAGuideGoesOnlineAndOfflineOnTime(): void
    {
        $id = $this->id('Draft guide');
        $this->as('reviewer');
        $this->plan($id, 'publish', '+1 hour');
        $this->plan($id, 'unpublish', '+2 hours');
        $this->assertSelectorTextContains('.toast', 'Planned.');
        $this->assertSelectorCount(2, 'button[name="cancel"]');

        $this->assertSame(0, $this->runDue());
        $this->assertSame(GuideStatus::Draft, $this->guide($id)->getStatus());
        $this->passes('publish');
        $this->assertSame(1, $this->runDue());
        $this->assertSame(GuideStatus::Published, $this->guide($id)->getStatus());
        $revision = $this->em()->getRepository(Revision::class)->findOneBy([], ['id' => 'DESC']);
        $this->assertSame(['publish:en', 'reviewer'], [$revision?->note, $revision?->username]);
        $this->passes('unpublish');
        $this->assertSame(1, $this->runDue());
        $this->assertSame(GuideStatus::Draft, $this->guide($id)->getStatus());
        $this->assertSame([], $this->planned());
    }

    public function testOneLanguageAtATime(): void
    {
        $id = $this->id('Draft guide');
        $this->save($id, ['title__ar' => 'دليل']);
        $this->as('reviewer');
        $this->plan($id, 'publish', '+1 hour', 'ar');
        $this->passes('publish');
        $this->runDue();
        $this->site("/ar/guides/$id", 200);
        $this->site("/en/guides/$id", 404);
    }

    public function testWhatCannotBeDoneSaysWhy(): void
    {
        $id = $this->id('Draft guide');
        $this->save($id, ['body' => '']);
        $this->as('reviewer');
        $this->plan($id, 'publish', '+1 hour');
        $this->passes('publish');
        $this->assertSame(0, $this->runDue());
        $this->assertSame(0, $this->runDue(), 'not tried again');
        $this->browser->request('GET', "/admin/guide/$id");
        $this->assertSelectorTextContains('[aria-labelledby="admin-schedule"] .text-danger', 'Not done: Not ready to be published. body');
        $this->browser->submitForm('Cancel');
        $this->assertSame([], $this->planned());
    }

    public function testAlreadyDoneOrDeleted(): void
    {
        $id = $this->id('Draft guide');
        $this->as('reviewer');
        $this->plan($id, 'publish', '+1 hour');
        $this->press($id, 'publish');
        $this->passes('publish');
        $this->assertSame(0, $this->runDue());
        $this->assertSame([], $this->planned());

        $this->plan($id, 'unpublish', '+1 hour');
        $manager = $this->em();
        $manager->remove($this->guide($id));
        $manager->flush();
        $this->assertSame([], $this->planned());
    }

    public function testOnlyThoseWhoMayPublishPlan(): void
    {
        $id = $this->id('Draft guide');
        $this->browser->request('GET', "/admin/guide/$id");
        $this->assertSelectorNotExists('[aria-labelledby="admin-schedule"]');
        $token = $this->browser->getCrawler()->filter('form[action$="/transition"] input[name="_token"]')->attr('value');
        $this->browser->request('POST', "/admin/guide/$id/schedule", ['_token' => $token, 'transition' => 'publish', 'locale' => 'en', 'due' => '2030-01-01T10:00']);
        $this->assertResponseStatusCodeSame(403);

        $this->as('reviewer');
        $this->plan($id, 'publish', '-1 hour');
        $this->assertSelectorTextContains('.toast', 'Choose a time in the future.');
        $token = $this->browser->getCrawler()->filter('form[action$="/schedule"] input[name="_token"]')->attr('value');
        foreach ([['submit', 'en'], ['publish', 'xx']] as [$transition, $locale]) {
            $this->browser->request('POST', "/admin/guide/$id/schedule", ['_token' => $token, 'transition' => $transition, 'locale' => $locale, 'due' => '2030-01-01T10:00']);
        }
        $this->assertSame([], $this->planned());
    }

    private function plan(int $id, string $transition, string $when, string $locale = 'en'): void
    {
        $this->browser->request('GET', "/admin/guide/$id");
        $this->browser->submitForm('Plan', ['transition' => $transition, 'locale' => $locale, 'due' => new \DateTimeImmutable($when)->format('Y-m-d\TH:i')]);
        $this->assertResponseRedirects("/admin/guide/$id");
        $this->browser->followRedirect();
    }

    private function passes(string $transition): void
    {
        $this->em()->getConnection()->executeStatement("UPDATE admin_schedule SET due_at = '2020-01-01 00:00:00' WHERE transition = ?", [$transition]);
    }

    private function runDue(): int
    {
        $this->em()->clear();
        $tester = new CommandTester(new Application(static::$kernel ?? static::bootKernel())->find('admin:publishing:run'));
        $tester->execute([]);
        $tester->assertCommandIsSuccessful();

        return (int) $tester->getDisplay();
    }

    /** @return list<PlannedTransition> */
    private function planned(): array
    {
        $this->em()->clear();

        return $this->em()->getRepository(PlannedTransition::class)->findAll();
    }
}
