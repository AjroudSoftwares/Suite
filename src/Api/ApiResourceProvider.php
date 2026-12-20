<?php

declare(strict_types=1);

namespace App\Api;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * Resources a module adds to the data API (and so to the MCP tools, *Tout exporter* and the API docs): implement it
 * in any service of the module, ContentResources collects them. A resource without "fields" is described from its
 * Doctrine mapping, like the core's business resources.
 *
 * @phpstan-import-type ApiResource from ContentResources
 * @phpstan-type MappedResource array{class: class-string, label: string, required: list<string>, readonly?: bool}
 */
#[AutoconfigureTag(self::TAG)]
interface ApiResourceProvider
{
    public const string TAG = 'app.api_resource_provider';

    /** @return array<string, ApiResource|MappedResource> by resource name */
    public function resources(): array;

    /** Where an item is shown on the public site (absolute URL of its default-language page), or null. */
    public function publicUrl(object $entity): ?string;
}
