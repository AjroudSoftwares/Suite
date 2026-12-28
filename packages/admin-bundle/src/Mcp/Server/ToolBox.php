<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Mcp\Server;

use AjroudSoftwares\AdminBundle\Mcp\Tool;
use AjroudSoftwares\AdminBundle\Mcp\ToolError;
use AjroudSoftwares\AdminBundle\Mcp\ToolProvider;
use Psr\Log\LoggerInterface;

/**
 * The tools the current app may use, and their calls.
 *
 * @internal
 */
final readonly class ToolBox
{
    /** @param iterable<ToolProvider> $providers */
    public function __construct(private iterable $providers, private ToolGate $gate, private ActivityLog $log, private LoggerInterface $logger)
    {
    }

    /** @return list<Tool> */
    public function tools(): array
    {
        $tools = [];
        foreach ($this->providers as $provider) {
            foreach ($provider->tools() as $tool) {
                if ($this->gate->opens($tool)) {
                    $tools[$tool->name] = $tool;
                }
            }
        }

        return array_values($tools);
    }

    /**
     * @param array<mixed> $arguments
     *
     * @return array{array<mixed>, bool}|null the answer and whether it is an error; null for an unknown or closed tool
     */
    public function call(string $name, array $arguments): ?array
    {
        $tool = array_find($this->tools(), static fn (Tool $tool): bool => $tool->name === $name);
        if ($tool === null) {
            $this->log->add('?', null, null, [], true);

            return null;
        }
        $failed = true;
        $answer = [];
        try {
            $answer = ($tool->handler)(Arguments::check($tool, $arguments));
            $failed = false;
        } catch (ToolError $e) {
            $answer = ['error' => $e->getMessage()] + $e->details;
        } catch (\Throwable $e) {
            $this->logger->error('AI apps: the tool "{tool}" failed: {error}', ['tool' => $name, 'error' => $e->getMessage(), 'exception' => $e]);
            $answer = ['error' => 'The server could not do this; nothing was saved by this call. The site\'s logs say why.'];
        }
        $this->log->add($name, $tool->subject ?? $arguments['resource'] ?? null, $arguments['id'] ?? $answer['id'] ?? null, $arguments, $failed);

        return [$answer, $failed];
    }
}
