<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Publishing;

use AjroudSoftwares\AdminBundle\Datagrid\ListQuery;
use AjroudSoftwares\AdminBundle\Field\FieldType;
use AjroudSoftwares\AdminBundle\Form\FormValues;
use AjroudSoftwares\AdminBundle\Publishing\Entity\Revision;
use AjroudSoftwares\AdminBundle\Resource\AdminResource;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\PropertyAccess\PropertyAccessorInterface;

/**
 * Opens an old version of a record in its edit form (?revision=ID). Nothing changes until the person saves, and the
 * state stays what it is: restoring a text never publishes it.
 *
 * @internal
 */
final readonly class RevisionRestorer
{
    public const string PARAMETER = 'revision';

    public function __construct(
        private RevisionStore $store,
        private LiveGuard $guard,
        private ListQuery $lists,
        private PropertyAccessorInterface $properties,
    ) {
    }

    /** @param FormInterface<object> $form after handleRequest() */
    public function open(Request $request, AdminResource $resource, object $record, FormInterface $form): ?Revision
    {
        if (!$request->query->has(self::PARAMETER) || $resource->config->getRevisions() === null) {
            return null;
        }
        $revision = $this->store->find($request->query->getInt(self::PARAMETER), $resource->name(), $this->lists->identifierValue($resource, $record));
        if ($revision === null) {
            return null;
        }
        $images = [];
        foreach ($resource->formFields() as $field) {
            if ($field->type === FieldType::Image && \array_key_exists($field->name, $revision->snapshot)) {
                $images[$field->name] = $revision->snapshot[$field->name];
            }
        }
        // An image is not an input that can wait, so it comes back only for those who may change what is online.
        if ($this->guard->mayChange($resource, $record, array_keys($images))) {
            foreach ($images as $name => $file) {
                $this->properties->setValue($record, $name, $file);
            }
        }
        if (!$form->isSubmitted()) {
            FormValues::fill($form, array_diff_key($revision->snapshot, $images));
        }

        return $revision;
    }
}
