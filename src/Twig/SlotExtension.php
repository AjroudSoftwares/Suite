<?php

declare(strict_types=1);

namespace App\Twig;

use App\Event\SlotEvent;
use App\Module\Modules;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;
use Twig\Attribute\AsTwigFunction;
use Twig\Environment;
use Twig\Markup;

/** Extension points for modules in templates (docs/11-ai-and-launch-plan.md §3 A). */
final readonly class SlotExtension
{
    public function __construct(
        private EventDispatcherInterface $dispatcher,
        private Modules $modules,
    ) {
    }

    /**
     * What modules add at this place of a page (SlotEvent); empty in Community.
     *
     * @param array<string, mixed> $context
     */
    #[AsTwigFunction('suite_slot', needsEnvironment: true)]
    public function slot(Environment $twig, string $name, array $context = []): Markup
    {
        $event = $this->dispatcher->dispatch(new SlotEvent($name, $context));
        $html = '';
        foreach ($event->parts() as $part) {
            $html .= \is_string($part) ? $part : $twig->render($part[0], $part[1] + $context);
        }

        return new Markup($html, 'UTF-8');
    }

    /** Whether a module runs here ("portal", "mcp"…): to show an "Enterprise" hint where its feature would be. */
    #[AsTwigFunction('suite_has_module')]
    public function hasModule(string $name): bool
    {
        return $this->modules->has($name);
    }
}
