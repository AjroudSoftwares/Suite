<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Mcp\Server;

use AjroudSoftwares\AdminBundle\Mcp\Resource;
use AjroudSoftwares\AdminBundle\Mcp\ResourceProvider;
use Psr\Log\LoggerInterface;

/**
 * The texts the current app may read.
 *
 * @internal
 */
final readonly class ResourceBox
{
    /** @param iterable<ResourceProvider> $providers */
    public function __construct(private iterable $providers, private ToolGate $gate, private ActivityLog $log, private LoggerInterface $logger)
    {
    }

    /** @return list<Resource> */
    public function resources(): array
    {
        $resources = [];
        foreach ($this->providers as $provider) {
            foreach ($provider->resources() as $resource) {
                if ($this->gate->allows($resource->role, $resource->subject)) {
                    $resources[$resource->uri] = $resource;
                }
            }
        }

        return array_values($resources);
    }

    /**
     * @return array<string, mixed> the answer to resources/read
     *
     * @throws ProtocolError
     */
    public function read(string $uri, bool $modern): array
    {
        $resource = array_find($this->resources(), static fn (Resource $resource): bool => $resource->uri === $uri);
        if ($resource === null) {
            throw new ProtocolError($modern ? ProtocolError::INVALID_PARAMS : ProtocolError::RESOURCE_NOT_FOUND, 'Unknown resource, or closed to AI apps. Call resources/list to see what is open.', data: ['uri' => $uri]);
        }
        try {
            $text = mb_scrub(($resource->text)());
        } catch (\Throwable $e) {
            $this->logger->error('AI apps: the resource "{uri}" failed: {error}', ['uri' => $uri, 'error' => $e->getMessage(), 'exception' => $e]);
            $this->log->add('resources/read', $resource->subject, null, [], true);

            throw new ProtocolError(ProtocolError::INTERNAL_ERROR, 'The server could not read this resource. The site\'s logs say why.');
        }
        $this->log->add('resources/read', $resource->subject, null, [], false);

        return ['contents' => [['uri' => $uri, 'mimeType' => $resource->mimeType, 'text' => $text]]];
    }
}
