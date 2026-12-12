<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Form;

use AjroudSoftwares\AdminBundle\Field\Field;
use AjroudSoftwares\AdminBundle\Field\FieldType;
use AjroudSoftwares\AdminBundle\Field\Page;
use AjroudSoftwares\AdminBundle\Resource\AdminResource;
use AjroudSoftwares\AdminBundle\Upload\FileStorage;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\PropertyAccess\PropertyAccessorInterface;
use Symfony\Component\Validator\Constraints\Image;

/**
 * Image fields in forms: an unmapped file input "<field>" (plus "<field>__remove" when there is an image). On save,
 * the file goes to FileStorage and the entity gets the stored value; replaced files are deleted after the flush.
 *
 * @internal
 */
final readonly class UploadFields
{
    public const string REMOVE = '__remove';
    private const array IMAGE_TYPES = ['image/jpeg', 'image/png', 'image/webp', 'image/gif', 'image/avif'];

    public function __construct(
        private FileStorage $storage,
        private PropertyAccessorInterface $properties,
    ) {
    }

    /**
     * @param FormBuilderInterface<object|null> $builder
     * @param array<string, mixed>              $options label, help… of the field
     */
    public function add(FormBuilderInterface $builder, Field $field, array $options, object $entity): void
    {
        $builder->add($field->name, FileType::class, [
            'mapped' => false,
            'required' => false,
            'constraints' => [new Image(maxSize: '8M', mimeTypes: self::IMAGE_TYPES)],
            'attr' => ['accept' => implode(',', self::IMAGE_TYPES)],
        ] + array_intersect_key($options, array_flip(['label', 'help'])));
        if ($this->current($entity, $field) !== null) {
            $builder->add($field->name . self::REMOVE, CheckboxType::class, ['mapped' => false, 'required' => false, 'label' => false]);
        }
    }

    /**
     * Applies the image inputs of a valid form to the entity, before it is flushed.
     *
     * @return list<string> stored values that were replaced or removed: pass them to delete() after the flush
     */
    public function apply(AdminResource $resource, object $entity, FormInterface $form): array
    {
        $obsolete = [];
        foreach ($resource->fieldsOn(Page::Form) as $field) {
            if ($field->type !== FieldType::Image || !$form->has($field->name)) {
                continue;
            }
            $current = $this->current($entity, $field);
            $file = $form->get($field->name)->getData();
            $remove = $form->has($field->name . self::REMOVE) && $form->get($field->name . self::REMOVE)->getData() === true;
            if ($file instanceof UploadedFile) {
                $this->properties->setValue($entity, $field->name, $this->storage->store($file, $field->getFolder() ?? $resource->name()));
            } elseif ($remove) {
                $this->properties->setValue($entity, $field->name, null);
            } else {
                continue;
            }
            if ($current !== null) {
                $obsolete[] = $current;
            }
        }

        return $obsolete;
    }

    /** @param list<string> $values */
    public function delete(array $values): void
    {
        foreach ($values as $value) {
            $this->storage->delete($value);
        }
    }

    public function url(string $value): string
    {
        return $this->storage->url($value);
    }

    private function current(object $entity, Field $field): ?string
    {
        $value = $this->properties->isReadable($entity, $field->name) ? $this->properties->getValue($entity, $field->name) : null;

        return \is_string($value) && $value !== '' ? $value : null;
    }
}
