<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Form;

use AjroudSoftwares\AdminBundle\Field\Field;
use AjroudSoftwares\AdminBundle\Field\FieldType;
use AjroudSoftwares\AdminBundle\Field\Page;
use AjroudSoftwares\AdminBundle\Media\Entity\Media;
use AjroudSoftwares\AdminBundle\Media\MediaLibrary;
use AjroudSoftwares\AdminBundle\Resource\AdminResource;
use AjroudSoftwares\AdminBundle\Upload\FileStorage;
use AjroudSoftwares\AdminBundle\Upload\RecordFiles;
use AjroudSoftwares\AdminBundle\Upload\UploadChanges;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\PropertyAccess\PropertyAccessorInterface;
use Symfony\Component\Validator\Constraints\Callback;
use Symfony\Component\Validator\Constraints\Image;
use Symfony\Component\Validator\Context\ExecutionContextInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Image fields in forms: an unmapped file input "<field>" (plus "<field>__remove" when there is an image). On save,
 * the file goes to FileStorage and the entity gets the stored value; RecordSaver deletes the files no longer needed.
 *
 * @internal
 */
final readonly class UploadFields
{
    public const string REMOVE = '__remove';
    /** Suffix of the input holding the id of an image chosen in the media library. */
    public const string MEDIA = '__media';
    public const array IMAGE_TYPES = ['image/jpeg', 'image/png', 'image/webp', 'image/gif', 'image/avif'];

    public function __construct(
        private FileStorage $storage,
        private PropertyAccessorInterface $properties,
        private RecordFiles $files,
        private TranslatorInterface $translator,
        private ?MediaLibrary $library = null,
    ) {
    }

    public static function constraint(): Image
    {
        return new Image(maxSize: '8M', mimeTypes: self::IMAGE_TYPES);
    }

    /** "cover" for "cover__remove" and "cover__media". */
    public static function fieldOf(string $input): string
    {
        return explode(self::MEDIA, explode(self::REMOVE, $input)[0])[0];
    }

    /**
     * @param FormInterface<mixed> $form
     */
    public static function changes(FormInterface $form, string $field): bool
    {
        $value = static fn (string $input): mixed => $form->has($input) ? $form->get($input)->getData() : null;

        return $value($field) !== null || $value($field . self::REMOVE) === true || !\in_array($value($field . self::MEDIA), [null, ''], true);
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
            'constraints' => [self::constraint()],
            'attr' => ['accept' => implode(',', self::IMAGE_TYPES)],
        ] + array_intersect_key($options, array_flip(['label', 'help'])));
        if ($this->library !== null) {
            $builder->add($field->name . self::MEDIA, HiddenType::class, ['mapped' => false, 'required' => false, 'error_bubbling' => false, 'constraints' => [new Callback(function (mixed $value, ExecutionContextInterface $context): void {
                if ($value !== null && $value !== '' && $this->chosen($value) === null) {
                    $context->addViolation($this->translator->trans('media.gone', [], 'AjroudAdmin'));
                }
            })]]);
        }
        if ($this->current($entity, $field) !== null) {
            $builder->add($field->name . self::REMOVE, CheckboxType::class, ['mapped' => false, 'required' => false, 'label' => false]);
        }
    }

    /** Applies the image inputs of a valid form to the entity, before it is flushed. */
    public function apply(AdminResource $resource, object $entity, FormInterface $form): UploadChanges
    {
        $stored = [];
        $replaced = [];
        $names = [];
        foreach ($resource->fieldsOn(Page::Form) as $field) {
            if ($field->type !== FieldType::Image || !$form->has($field->name)) {
                continue;
            }
            $current = $this->current($entity, $field);
            $file = $form->get($field->name)->getData();
            $remove = $form->has($field->name . self::REMOVE) && $form->get($field->name . self::REMOVE)->getData() === true;
            $chosen = $form->has($field->name . self::MEDIA) ? $this->chosen($form->get($field->name . self::MEDIA)->getData()) : null;
            if ($file instanceof UploadedFile) {
                try {
                    $stored[] = $value = $this->storage->store($file, $field->getFolder() ?? $resource->name());
                } catch (\Throwable $e) {
                    $this->files->discard($stored); // the form's other files

                    throw $e;
                }
                $names[$value] = $file->getClientOriginalName();
                $this->properties->setValue($entity, $field->name, $value);
            } elseif ($chosen !== null) {
                $this->properties->setValue($entity, $field->name, $chosen->file);
            } elseif ($remove) {
                $this->properties->setValue($entity, $field->name, null);
            } else {
                continue;
            }
            if ($current !== null) {
                $replaced[] = $current;
            }
        }

        return new UploadChanges($stored, $replaced, $names);
    }

    public function url(string $value): string
    {
        return $this->storage->url($value);
    }

    private function chosen(mixed $id): ?Media
    {
        return is_numeric($id) ? $this->library?->find((int) $id) : null;
    }

    private function current(object $entity, Field $field): ?string
    {
        $value = $this->properties->isReadable($entity, $field->name) ? $this->properties->getValue($entity, $field->name) : null;

        return \is_string($value) && $value !== '' ? $value : null;
    }
}
