<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Editing;

use AjroudSoftwares\AdminBundle\Form\FormValues;
use AjroudSoftwares\AdminBundle\Publishing\RevisionStore;
use AjroudSoftwares\AdminBundle\Resource\AdminResource;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;

/**
 * Keeps two people from overwriting each other in the edit form, and brings back text that was not saved.
 *
 * @internal
 */
final readonly class EditSessions
{
    /** Query parameter that opens the form with the unsaved text. */
    public const string PARAMETER = 'unsaved';
    /** Name of the hidden input with the FormVersion. */
    public const string VERSION = '_version';

    public function __construct(private OpenForms $forms, private TokenStorageInterface $tokens, private ?RevisionStore $revisions = null)
    {
    }

    /**
     * Before the form reads the request. An input only the other person changed takes their value; one that both
     * changed is a conflict.
     *
     * @param string                $id   empty for a new record
     * @param FormInterface<object> $form not submitted
     */
    public function open(Request $request, AdminResource $resource, string $id, FormInterface $form): ?EditSession
    {
        $rules = $resource->config->getSafeEditing();
        if ($rules === null) {
            return null;
        }
        $current = FormVersion::of($form);
        $opened = $request->isMethod('POST') && $id !== '' ? FormVersion::read($request->request->getString(self::VERSION)) : null;
        $conflicts = $opened !== null ? $this->merge($request, $form, $opened, $current) : [];
        $user = $this->username();
        $unsaved = $rules->autosave && !$request->isMethod('POST') ? $this->forms->find($resource->name(), $id, $user) : null;
        $unsaved = $unsaved?->values !== null ? $unsaved : null;
        $restored = $unsaved !== null && $request->query->has(self::PARAMETER);

        return new EditSession(
            $id,
            $restored && $unsaved->version !== null ? $unsaved->version : (string) $current,
            $conflicts,
            $conflicts !== [] ? ($this->revisions?->latest($resource->name(), $id, 1)[0] ?? null)?->username : null,
            $this->forms->others($resource->name(), $id, $user),
            $unsaved,
            $restored,
            $rules->autosave,
        );
    }

    public function saved(AdminResource $resource, string $id): void
    {
        $this->forms->forget($resource->name(), $id, $this->username());
    }

    /**
     * @param FormInterface<object> $form
     *
     * @return list<string>
     */
    private function merge(Request $request, FormInterface $form, FormVersion $opened, FormVersion $current): array
    {
        $sent = $request->request->all($form->getName());
        $conflicts = [];
        foreach ($current->changedIn($opened) as $input) {
            $value = $sent[$input] ?? null;
            if ($current->has($input, $value)) {
                continue; // both typed the same
            }
            if (!$opened->has($input, $value)) {
                $conflicts[] = $input;
                continue;
            }
            $sent[$input] = FormValues::of($form->get($input));
            if ($sent[$input] === null) {
                unset($sent[$input]); // an unchecked box is not sent
            }
        }
        $request->request->set($form->getName(), $sent);

        return $conflicts;
    }

    private function username(): string
    {
        return $this->tokens->getToken()?->getUserIdentifier() ?? '';
    }
}
