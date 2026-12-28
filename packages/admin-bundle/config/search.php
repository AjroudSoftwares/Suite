<?php

declare(strict_types=1);

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

use AjroudSoftwares\AdminBundle\Command\SearchIndexCommand;
use AjroudSoftwares\AdminBundle\Command\SearchSyncCommand;
use AjroudSoftwares\AdminBundle\Search\MeilisearchEngine;
use AjroudSoftwares\AdminBundle\Search\SearchEngine;
use AjroudSoftwares\AdminBundle\Search\SearchIndexer;
use AjroudSoftwares\AdminBundle\Search\SearchListener;
use AjroudSoftwares\AdminBundle\Search\SearchQueue;
use AjroudSoftwares\AdminBundle\Search\SiteSearch;
use Symfony\Component\HttpClient\HttpClient;
use Symfony\Contracts\HttpClient\HttpClientInterface;

// Services of the site search, loaded only when ajroud_admin.search is on (OptionalModules::load()).
return static function (ContainerConfigurator $container): void {
    $services = $container->services()
        ->defaults()
            ->autowire()
            ->autoconfigure()
            ->private();

    if (class_exists(HttpClient::class)) {
        $services->set('ajroud_admin.search.http_client', HttpClientInterface::class)->autowire(false)->factory([HttpClient::class, 'create']);
        $services->set(MeilisearchEngine::class)->args([service('ajroud_admin.search.http_client'), param('ajroud_admin.search.url'), param('ajroud_admin.search.key'), param('ajroud_admin.search.prefix')]);
        $services->alias(SearchEngine::class, MeilisearchEngine::class);
    }
    $services->set(SearchQueue::class);
    $services->set(SearchIndexer::class);
    $services->set(SearchListener::class);
    $services->set(SiteSearch::class)->public(); // public API: for the site's own pages
    $services->set(SearchIndexCommand::class);
    $services->set(SearchSyncCommand::class);
};
