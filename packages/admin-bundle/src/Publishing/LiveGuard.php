<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Publishing;

use AjroudSoftwares\AdminBundle\Change\HeldChanges;
use AjroudSoftwares\AdminBundle\Change\Entity\HeldChange;
use AjroudSoftwares\AdminBundle\Datagrid\ListQuery;
use AjroudSoftwares\AdminBundle\Form\TranslationFields;
use AjroudSoftwares\AdminBundle\Resource\AdminResource;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Keeps what is online as it is when someone who may not publish changes it: the edit form's changes are held for a
 * person who may, the other ways to save (list, import) are refused.
 *
 * @internal
 */
final readonly class LiveGuard
{
    public function __construct(
        private RecordStates $states,
        private RecordChanges $changes,
        private PublishRight $right,
        private HeldChanges $held,
        private ListQuery $lists,
        private TranslationFields $translations,
        private TokenStorageInterface $tokens,
        private TranslatorInterface $translator,
    ) {
    }

    /**
     * Whether changing these inputs changes a public page.
     *
     * @param list<string> $inputs
     */
    public function touchesLive(AdminResource $resource, object $record, array $inputs): bool
    {
        return $resource->config->getPublishing() !== null && $inputs !== []
            && $this->affected($resource, $record, $inputs, $this->states->live($resource, $record)) !== [];
    }

    /**
     * The languages, among some with a state of their own, whose page shows one of these inputs.
     *
     * @param list<string> $inputs
     * @param list<string> $among
     *
     * @return list<string>
     */
    public function affected(AdminResource $resource, object $record, array $inputs, array $among): array
    {
        if ($inputs === [] || $among === [] || $resource->config->getPublishing()?->isPerLanguage() !== true) {
            return $inputs !== [] ? $among : [];
        }
        $main = $this->translations->defaultLocale();
        $texts = null;
        $affected = [];
        foreach ($inputs as $input) {
            [$name, $locale] = explode(TranslationFields::SEPARATOR, $input, 2) + [1 => $main];
            if ($resource->field($name)?->isTranslatable() !== true) {
                return $among; // a value every language shows
            }
            $affected[$locale] = true;
            if ($locale === $main) {
                // A page in another language shows the main text where its own is missing.
                $texts ??= $this->translations->load($record);
                foreach ($among as $other) {
                    if (($texts[$other][$name] ?? '') === '') {
                        $affected[$other] = true;
                    }
                }
            }
        }

        return array_values(array_filter($among, static fn (string $locale): bool => isset($affected[$locale])));
    }

    /**
     * Whether the current user may change these inputs at once.
     *
     * @param list<string> $inputs
     */
    public function mayChange(AdminResource $resource, object $record, array $inputs): bool
    {
        return $resource->config->getPublishing() === null || $this->right->mayPublish($resource) || !$this->touchesLive($resource, $record, $inputs);
    }

    /** The change of this record the current user already proposed, shown again when they open the form. */
    public function pending(AdminResource $resource, object $record): ?HeldChange
    {
        return $resource->config->getPublishing() !== null && !$this->right->mayPublish($resource)
            ? $this->held->pending($resource->name(), $this->lists->identifierValue($resource, $record), $this->username(), null)
            : null;
    }

    /**
     * Holds a valid submission of the edit form that the user may not put online.
     *
     * @param FormInterface<object> $form
     *
     * @return bool true when it is held; false: go on, unless the form now has an error
     */
    public function hold(AdminResource $resource, object $record, FormInterface $form, Request $request): bool
    {
        $inputs = $this->blocked($resource, $record, $form);
        if ($inputs === []) {
            return false;
        }
        $images = $this->changes->images($resource, $form);
        if ($images !== []) {
            foreach ($images as $image) {
                $form->get($image)->addError(new FormError($this->translator->trans('publishing.error.image', [], 'AjroudAdmin')));
            }

            return false;
        }
        $sent = $request->request->all($form->getName());
        $id = $this->lists->identifierValue($resource, $record);
        $earlier = $this->held->pending($resource->name(), $id, $this->username(), null);
        $values = [];
        foreach ($inputs as $input) {
            $values[$input] = $sent[$input] ?? null;
        }
        $this->lists->manager($resource)->clear(); // the form changed the record in memory: forget it
        $this->held->hold($resource->name(), $id, $values, $earlier?->getId(), $this->username(), null);

        return true;
    }

    /**
     * For the forms whose changes cannot wait: adds an error when the user may not put them online.
     *
     * @param FormInterface<object> $form submitted
     */
    public function refuse(AdminResource $resource, object $record, FormInterface $form): void
    {
        if ($this->blocked($resource, $record, $form) !== []) {
            $form->addError(new FormError($this->translator->trans('publishing.error.live', [], 'AjroudAdmin')));
        }
    }

    /**
     * @param FormInterface<object> $form
     *
     * @return list<string> the changed inputs, when at least one changes a public page the user may not change
     */
    private function blocked(AdminResource $resource, object $record, FormInterface $form): array
    {
        if ($resource->config->getPublishing() === null || $this->right->mayPublish($resource)) {
            return [];
        }
        $inputs = $this->changes->of($resource, $record, $form);

        return $this->touchesLive($resource, $record, $inputs) ? $inputs : [];
    }

    private function username(): string
    {
        return $this->tokens->getToken()?->getUserIdentifier() ?? '';
    }
}
