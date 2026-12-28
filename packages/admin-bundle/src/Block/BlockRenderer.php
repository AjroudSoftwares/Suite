<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Block;

use AjroudSoftwares\AdminBundle\Source\Citations;
use AjroudSoftwares\AdminBundle\Source\Entity\Source;
use AjroudSoftwares\AdminBundle\Source\Sources;
use AjroudSoftwares\AdminBundle\Twig\TemplateResolver;
use Twig\Environment;

/**
 * Shows blocks with their templates, on the site and in the admin.
 *
 * @internal
 */
final readonly class BlockRenderer
{
    public function __construct(private Environment $twig, private TemplateResolver $templates, private ?Sources $sources = null)
    {
    }

    /** @param object|null $record links the citations ([^1]) of the blocks to its sources */
    public function render(?string $text, ?object $record = null): string
    {
        $html = '';
        foreach (Blocks::read($text) as $block) {
            // A type that no longer exists has no template: it is left out.
            $template = preg_match('/^[a-z][a-z0-9_]*$/', $block['type']) === 1
                ? array_find($this->templates->candidates('blocks/' . $block['type'] . '.html.twig'), $this->twig->getLoader()->exists(...))
                : null;
            if ($template !== null) {
                $html .= $this->twig->render($template, ['block' => $block]);
            }
        }

        return $record !== null && $this->sources !== null
            ? Citations::link($html, array_map(static fn (Source $source): int => $source->number, $this->sources->of($record)))
            : $html;
    }
}
