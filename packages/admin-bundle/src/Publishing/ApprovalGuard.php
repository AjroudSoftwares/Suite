<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Publishing;

use AjroudSoftwares\AdminBundle\Mcp\CurrentAgent;
use AjroudSoftwares\AdminBundle\Resource\AdminResource;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;

/**
 * Makes sure that what goes online is what somebody approved: when a person or an AI app that may not publish changes
 * an approved or planned record, it goes back to review and its plan is cancelled. LiveGuard does the same for what is
 * online already.
 *
 * @internal
 */
final readonly class ApprovalGuard
{
    public function __construct(
        private Workflows $workflows,
        private RecordStates $states,
        private RecordChanges $changes,
        private LiveGuard $live,
        private PublishRight $right,
        private ReviewNotes $notes,
        private RevisionRecorder $revisions,
        private TokenStorageInterface $tokens,
        private EntityManagerInterface $manager,
        private ?CurrentAgent $agent = null,
    ) {
    }

    /**
     * Before saving a submitted form: the languages whose approval or plan ends with it.
     *
     * @param FormInterface<covariant mixed> $form
     *
     * @return list<string>
     */
    public function ended(AdminResource $resource, object $record, FormInterface $form): array
    {
        /** @var FormInterface<object> $form */
        return $this->isFree($resource) ? [] : $this->endedBy($resource, $record, $this->changes->of($resource, $record, $form));
    }

    /**
     * In the transaction of the change, before the record is flushed.
     *
     * @param list<string> $locales from ended()
     */
    public function reopen(AdminResource $resource, object $record, array $locales): void
    {
        $rules = $resource->config->getPublishing();
        if ($rules === null || $locales === []) {
            return;
        }
        $username = $this->tokens->getToken()?->getUserIdentifier() ?? '';
        $app = $this->agent?->grantId() !== null ? $this->agent->app() : null;
        foreach ($locales as $locale) {
            $place = $this->states->place($resource, $record, $locale);
            $before = $this->workflows->beforeApproval($rules, $place);
            if ($before !== null) {
                $this->notes->add($resource, $record, $locale, $username, $app);
            }
            $this->notes->cancel($resource, $record, $locale, $this->workflows->publishing($rules), self::author($username, $app));
            $next = $before ?? $this->workflows->submitted($rules, $place);
            if ($next !== null) {
                $this->states->set($resource, $record, $locale, $next);
            }
        }
    }

    /**
     * Makes a change that has no form of the record, such as adding a source.
     *
     * @param \Closure(): void $change
     */
    public function change(AdminResource $resource, object $record, string $input, \Closure $change): void
    {
        $locales = $this->isFree($resource) ? [] : $this->endedBy($resource, $record, [$input]);
        if ($locales === []) {
            $change();

            return;
        }
        $this->revisions->remember($resource, $record);
        $this->manager->wrapInTransaction(function () use ($resource, $record, $locales, $change): void {
            $this->reopen($resource, $record, $locales);
            $change();
        });
        $this->revisions->recordNow($resource, $record, RevisionRecorder::UPDATED);
    }

    /** "Claude (ann)" */
    public static function author(string $username, ?string $app): string
    {
        return $app !== null ? \sprintf('%s (%s)', $app, $username) : $username;
    }

    /**
     * @param list<string> $inputs
     *
     * @return list<string>
     */
    private function endedBy(AdminResource $resource, object $record, array $inputs): array
    {
        $rules = $resource->config->getPublishing();
        if ($rules === null || $inputs === []) {
            return [];
        }
        $planned = $this->notes->planned($resource, $record, $this->workflows->publishing($rules));
        $places = $this->states->places($resource, $record);
        $decided = array_filter($places, fn (string $place, string $locale): bool => !$rules->isLive($place)
            && (\in_array($locale, $planned, true) || $this->workflows->beforeApproval($rules, $place) !== null), \ARRAY_FILTER_USE_BOTH);

        return $this->live->affected($resource, $record, $inputs, array_keys($decided));
    }

    private function isFree(AdminResource $resource): bool
    {
        return $resource->config->getPublishing() === null || $this->right->mayPublish($resource);
    }
}
