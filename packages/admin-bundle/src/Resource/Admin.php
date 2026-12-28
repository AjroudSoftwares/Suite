<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Resource;

use AjroudSoftwares\AdminBundle\Config\AdminConfig;
use AjroudSoftwares\AdminBundle\Field\Fields;
use Doctrine\ORM\QueryBuilder;

/**
 * Base class of an admin. An admin only *describes* pages; the bundle's services do the work.
 * Every method is optional: an empty subclass with #[AsAdmin] gives a working CRUD guessed from Doctrine metadata.
 * Reference: docs/reference/admin-class.md.
 */
abstract class Admin
{
    /** Declares the fields, once, with the pages they appear on. Default: every field guessed from the entity. */
    public function fields(Fields $fields): void
    {
        $fields->guess();
    }

    /** Page settings: default sort, page size, disabled actions. */
    public function configure(AdminConfig $config): void
    {
    }

    /**
     * Restricts the records this admin can list, show, edit and delete (for example to the current user's).
     * $alias is the alias of the entity in the query.
     */
    public function query(QueryBuilder $query, string $alias): void
    {
    }

    /**
     * Creates the object edited by the "Add" form.
     *
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    public function createEntity(string $class): object
    {
        return new $class();
    }

    /**
     * Runs when the create ($creating) or edit form was submitted and is valid, before the record is saved: set
     * computed values, stamp, sign. It runs in the transaction that saves the record and its translations: throwing
     * stops the save and undoes what was written.
     */
    public function beforeSave(object $entity, bool $creating): void
    {
    }

    /** Runs once the record from the create or edit form is saved and committed: send an email, dispatch a message. */
    public function afterSave(object $entity, bool $creating): void
    {
    }
}
