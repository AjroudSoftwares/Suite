<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Publishing;

use AjroudSoftwares\AdminBundle\Twig\LabelTranslator;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Labels and colors of places and transitions: the built-in ones are translated by the bundle, those of the app's own
 * workflow with "publishing.place.<name>" and "publishing.transition.<name>" (domain AjroudAdmin), else humanized.
 *
 * @internal
 */
final readonly class PlaceLabels
{
    private const array COLORS = [
        Workflows::DRAFT => 'secondary', Workflows::IN_REVIEW => 'warning', Workflows::APPROVED => 'info', Workflows::PUBLISHED => 'success',
    ];
    private const array STYLES = ['submit' => 'primary', 'publish' => 'success', 'approve' => 'primary', 'unpublish' => 'danger'];

    public function __construct(private TranslatorInterface $translator)
    {
    }

    public function label(string $place): string
    {
        return $this->translated('publishing.place.' . $place, $place);
    }

    public function transition(string $name): string
    {
        return $this->translated('publishing.transition.' . $name, $name);
    }

    /** Bootstrap color of a place. */
    public function color(string $place, bool $live): string
    {
        return $live ? 'success' : self::COLORS[$place] ?? 'secondary';
    }

    /** Bootstrap style of a transition's button. */
    public function style(string $transition): string
    {
        return self::STYLES[$transition] ?? 'secondary';
    }

    private function translated(string $key, string $name): string
    {
        $text = $this->translator->trans($key, [], 'AjroudAdmin');

        return $text !== $key ? $text : LabelTranslator::humanize($name);
    }
}
