<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Twig;

use AjroudSoftwares\AdminBundle\Block\BlockRenderer;
use AjroudSoftwares\AdminBundle\Comment\CommentAccess;
use AjroudSoftwares\AdminBundle\Comment\Comments;
use AjroudSoftwares\AdminBundle\Comment\CommentsView;
use AjroudSoftwares\AdminBundle\Media\Entity\Media;
use AjroudSoftwares\AdminBundle\Media\MediaLibrary;
use AjroudSoftwares\AdminBundle\Moderation\ModerationCounts;
use AjroudSoftwares\AdminBundle\Resource\AdminResource;
use AjroudSoftwares\AdminBundle\Source\Entity\Source;
use AjroudSoftwares\AdminBundle\Source\SourceCheck;
use AjroudSoftwares\AdminBundle\Source\Sources;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * Twig functions for contents, in the admin and on the site: blocks, sources. Those of the sources module exist, and
 * answer "nothing", when it is off.
 *
 * @internal
 */
final class ContentExtension extends AbstractExtension
{
    public function __construct(private readonly BlockRenderer $blocks, private readonly ModerationCounts $moderation, private readonly TranslatorInterface $translator, private readonly ?Sources $sources = null, private readonly ?SourceCheck $check = null, private readonly ?Comments $comments = null, private readonly ?CommentAccess $commentAccess = null, private readonly ?MediaLibrary $media = null)
    {
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('admin_blocks', $this->blocks->render(...), ['is_safe' => ['html']]),
            new TwigFunction('admin_block_label', $this->label(...)),
            new TwigFunction('admin_sources', $this->sources(...)),
            new TwigFunction('admin_cite', $this->cite(...), ['is_safe' => ['html']]),
            new TwigFunction('admin_media', $this->media(...)),
            new TwigFunction('admin_moderation', $this->moderation->of(...)),
            new TwigFunction('admin_comments', $this->comments(...)),
            new TwigFunction('admin_source_problems', $this->problems(...)),
        ];
    }

    /** A label of the bundle's own block types, or one of the app (text or key of its "messages"). */
    public function label(string $label): string
    {
        return $this->translator->trans($label, [], str_starts_with($label, 'blocks.') ? 'AjroudAdmin' : null);
    }

    /** Null when the file is not in the library, or the module is off. */
    public function media(?string $file): ?Media
    {
        return $this->media?->of($file);
    }

    /** Null when the module is off, the admin has no comments, or the user may not read them. */
    public function comments(AdminResource $resource, object $record): ?CommentsView
    {
        return $this->comments !== null && $this->commentAccess?->isGranted($resource) === true
            ? new CommentsView($this->comments->threads($resource, $record), $this->comments->fields($resource), $this->comments)
            : null;
    }

    /** @return list<Source> */
    public function sources(object $record): array
    {
        return $this->sources?->of($record) ?? [];
    }

    public function cite(?string $html, object $record): string
    {
        if ($this->sources === null) {
            throw new \LogicException('admin_cite() needs "sources: true" under "ajroud_admin" in config/packages/ajroud_admin.yaml.');
        }

        return $this->sources->cite((string) $html, $record);
    }

    /** @return list<string> */
    public function problems(AdminResource $resource, object $record): array
    {
        return $this->check?->problems($resource, $record) ?? [];
    }
}
