<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Moderation;

use AjroudSoftwares\AdminBundle\Action\ActionResult;
use AjroudSoftwares\AdminBundle\Attribute\AsAction;
use AjroudSoftwares\AdminBundle\Config\Action;
use AjroudSoftwares\AdminBundle\Config\ActionScope;
use AjroudSoftwares\AdminBundle\Config\AdminConfig;
use AjroudSoftwares\AdminBundle\Field\Field;
use AjroudSoftwares\AdminBundle\Field\Fields;
use AjroudSoftwares\AdminBundle\Resource\Admin;

/**
 * Base class of an admin for what visitors write (an entity that implements Moderated): tabs with the number of
 * pending ones, and buttons to approve or mark as spam, one by one or several at once. Call status() in fields() and,
 * if you override it, parent::configure().
 */
abstract class ModerationAdmin extends Admin
{
    public function configure(AdminConfig $config): void
    {
        $config->disable(Action::New);
        // An AI app never lets a comment through, and an approved one is public.
        $config->agents()
            ->protect($this->statusProperty())
            ->publicWhen(static fn (Moderated $record): bool => $record->getModerationStatus() === ModerationStatus::Approved);
    }

    /** Property of the entity that holds the ModerationStatus. */
    public function statusProperty(): string
    {
        return 'status';
    }

    /** Adds the status to the list and the filters; it changes with the buttons only. */
    final protected function status(Fields $fields): Field
    {
        return $fields->choice($this->statusProperty(), ModerationStatus::class)->filterable()->hideOnForm();
    }

    #[AsAction(label: 'moderation.approve', icon: 'bi:check2', style: 'success', domain: 'AjroudAdmin')]
    public function approve(Moderated $record): ActionResult
    {
        return self::moderate([$record], ModerationStatus::Approved);
    }

    #[AsAction(label: 'moderation.spam', icon: 'bi:slash-circle', domain: 'AjroudAdmin')]
    public function spam(Moderated $record): ActionResult
    {
        return self::moderate([$record], ModerationStatus::Spam);
    }

    /** @param list<Moderated> $records */
    #[AsAction(scope: ActionScope::Batch, label: 'moderation.approve', icon: 'bi:check2', style: 'success', domain: 'AjroudAdmin')]
    public function approveSelected(array $records): ActionResult
    {
        return self::moderate($records, ModerationStatus::Approved);
    }

    /** @param list<Moderated> $records */
    #[AsAction(scope: ActionScope::Batch, label: 'moderation.spam', icon: 'bi:slash-circle', domain: 'AjroudAdmin')]
    public function spamSelected(array $records): ActionResult
    {
        return self::moderate($records, ModerationStatus::Spam);
    }

    /** @param list<Moderated> $records */
    #[AsAction(scope: ActionScope::Batch, label: 'moderation.pending', icon: 'bi:arrow-counterclockwise', domain: 'AjroudAdmin')]
    public function unmoderateSelected(array $records): ActionResult
    {
        return self::moderate($records, ModerationStatus::Pending);
    }

    /** @param list<Moderated> $records */
    private static function moderate(array $records, ModerationStatus $status): ActionResult
    {
        foreach ($records as $record) {
            $record->moderate($status);
        }

        return ActionResult::success('moderation.done.' . $status->value, ['%number%' => (string) \count($records)])->withDomain('AjroudAdmin');
    }
}
