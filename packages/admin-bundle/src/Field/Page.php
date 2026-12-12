<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Field;

/** Where a field can appear. "Form" covers both the create and the edit pages. */
enum Page: string
{
    case Index = 'index';
    case Detail = 'detail';
    case Form = 'form';
    case Filter = 'filter';
}
