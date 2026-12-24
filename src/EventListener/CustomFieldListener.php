<?php

declare(strict_types=1);

namespace App\EventListener;

use App\Entity\CustomField;
use App\Service\CustomFields;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsEntityListener;
use Doctrine\ORM\Event\PostRemoveEventArgs;
use Doctrine\ORM\Events;

/**
 * Deleting a custom field deletes its values from the records (their custom_fields column), so that they do not
 * stay hidden in the data API and the export, and records can still be saved (CustomValues refuses unknown names).
 */
#[AsEntityListener(event: Events::postRemove, entity: CustomField::class)]
#[AsEntityListener(event: Events::postPersist, entity: CustomField::class)]
#[AsEntityListener(event: Events::postUpdate, entity: CustomField::class)]
final readonly class CustomFieldListener
{
    private const array TABLES = ['prospect' => 'prospect', 'product' => 'product', 'deal' => 'deal', 'supplier' => 'supplier'];

    public function __construct(private CustomFields $fields)
    {
    }

    public function postPersist(CustomField $field): void
    {
        $this->fields->reset();
    }

    public function postUpdate(CustomField $field): void
    {
        $this->fields->reset();
    }

    public function postRemove(CustomField $field, PostRemoveEventArgs $event): void
    {
        $this->fields->reset();
        $table = self::TABLES[$field->getResource()] ?? null;
        if ($table === null) {
            return;
        }
        $path = '$."' . $field->getName() . '"';
        $event->getObjectManager()->getConnection()->executeStatement(
            sprintf("UPDATE %s SET custom_fields = NULLIF(json_remove(custom_fields, :path), '{}') WHERE json_extract(custom_fields, :path) IS NOT NULL", $table),
            ['path' => $path],
        );
    }
}
