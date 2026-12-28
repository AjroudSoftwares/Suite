<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Search;

/** The search engine did not answer, or refused. Catch it to tell the visitor that the search is resting. */
final class SearchUnavailable extends \RuntimeException
{
}
