<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Config;

/** Where a custom action (#[AsAction]) appears and what its method receives. */
enum ActionScope: string
{
    /** A button on each row and on the detail page; the method receives the record. */
    case Row = 'row';
    /** In the "selected rows" menu of the list; the method receives a list of records. */
    case Batch = 'batch';
    /** A button next to the list title; the method receives nothing. */
    case Page = 'page';
}
