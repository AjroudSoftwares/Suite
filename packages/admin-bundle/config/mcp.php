<?php

declare(strict_types=1);

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

use AjroudSoftwares\AdminBundle\Mcp\AdminSubjects;
use AjroudSoftwares\AdminBundle\Mcp\AgentPermissions;
use AjroudSoftwares\AdminBundle\Mcp\AgentTokens;
use AjroudSoftwares\AdminBundle\Mcp\Apps\AppsController;
use AjroudSoftwares\AdminBundle\Mcp\CurrentAgent;
use AjroudSoftwares\AdminBundle\Mcp\McpAuthenticator;
use AjroudSoftwares\AdminBundle\Mcp\McpModule;
use AjroudSoftwares\AdminBundle\Mcp\McpSettings;
use AjroudSoftwares\AdminBundle\Mcp\McpUrls;
use AjroudSoftwares\AdminBundle\Mcp\OAuth\ClientDocument;
use AjroudSoftwares\AdminBundle\Mcp\OAuth\Clients;
use AjroudSoftwares\AdminBundle\Mcp\OAuth\ConsentController;
use AjroudSoftwares\AdminBundle\Mcp\OAuth\Grants;
use AjroudSoftwares\AdminBundle\Mcp\OAuth\MetadataController;
use AjroudSoftwares\AdminBundle\Mcp\OAuth\TokenController;
use AjroudSoftwares\AdminBundle\Mcp\PermissionSubjects;
use AjroudSoftwares\AdminBundle\Mcp\Record\AdminTools;
use AjroudSoftwares\AdminBundle\Mcp\Record\RecordFields;
use AjroudSoftwares\AdminBundle\Mcp\Record\RecordInput;
use AjroudSoftwares\AdminBundle\Mcp\Record\RecordReader;
use AjroudSoftwares\AdminBundle\Mcp\Record\RecordWriter;
use AjroudSoftwares\AdminBundle\Mcp\RequestLimiter;
use AjroudSoftwares\AdminBundle\Mcp\Server\ActivityLog;
use AjroudSoftwares\AdminBundle\Mcp\Server\McpController;
use AjroudSoftwares\AdminBundle\Mcp\Server\Protocol;
use AjroudSoftwares\AdminBundle\Mcp\Server\ResourceBox;
use AjroudSoftwares\AdminBundle\Mcp\Server\ToolBox;
use AjroudSoftwares\AdminBundle\Mcp\Server\ToolGate;
use Symfony\Component\HttpClient\HttpClient;
use Symfony\Component\HttpClient\NoPrivateNetworkHttpClient;
use Symfony\Contracts\HttpClient\HttpClientInterface;

// Services of the MCP module, loaded only when ajroud_admin.mcp is enabled (McpModule::load()).
return static function (ContainerConfigurator $container): void {
    $services = $container->services()
        ->defaults()
            ->autowire()
            ->autoconfigure()
            ->private();

    $services->set(McpSettings::class); // arguments from the configuration
    $services->set(McpUrls::class);
    $services->set(RequestLimiter::class)->args([null]); // limiter from the configuration

    // Who calls, and what they may do.
    $services->set(AgentTokens::class)->public();
    $services->set(McpAuthenticator::class);
    $services->set(CurrentAgent::class)->public();
    $services->set(AdminSubjects::class);
    $services->alias(PermissionSubjects::class, AdminSubjects::class);
    $services->set(AgentPermissions::class)->public();
    $services->set(ToolGate::class);

    // OAuth server. The documents of apps come from addresses the browser gives: public addresses only.
    if (McpModule::readsClientDocuments()) {
        $services->set('ajroud_admin.mcp.http_client.inner', HttpClientInterface::class)->factory([HttpClient::class, 'create']);
        $services->set('ajroud_admin.mcp.http_client', NoPrivateNetworkHttpClient::class)->autowire(false)->args([service('ajroud_admin.mcp.http_client.inner')]);
    }
    $services->set(ClientDocument::class)->arg('$http', service('ajroud_admin.mcp.http_client')->nullOnInvalid());
    $services->set(Clients::class);
    $services->set(Grants::class);
    $services->set(MetadataController::class)->public()->tag('controller.service_arguments');
    $services->set(TokenController::class)->public()->tag('controller.service_arguments');
    $services->set(ConsentController::class)->public()->tag('controller.service_arguments');

    // Protocol and tools.
    $services->set(ActivityLog::class);
    $services->set(ToolBox::class)->arg('$providers', tagged_iterator('ajroud_admin.mcp_tools'));
    $services->set(ResourceBox::class)->arg('$providers', tagged_iterator('ajroud_admin.mcp_resources'));
    $services->set(Protocol::class)->arg('$prompts', tagged_iterator('ajroud_admin.mcp_prompts'));
    $services->set(McpController::class)->public()->tag('controller.service_arguments');

    // Records of the admins.
    $services->set(RecordFields::class);
    $services->set(RecordReader::class);
    $services->set(RecordInput::class);
    $services->set(RecordWriter::class);
    $services->set(AdminTools::class)->autoconfigure(false)->tag('ajroud_admin.mcp_tools', ['priority' => 100]); // listed before the app's own

    $services->set(AppsController::class)->public()->tag('controller.service_arguments')
        ->arg('$sections', tagged_iterator('ajroud_admin.mcp_section'));
};
