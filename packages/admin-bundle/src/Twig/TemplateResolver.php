<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Twig;

use AjroudSoftwares\AdminBundle\Config\AdminSettings;
use AjroudSoftwares\AdminBundle\Field\Field;
use Twig\Environment;

/**
 * Finds the template to render: the most specific existing candidate wins (docs/concepts/template-resolution.md).
 *
 *     page "crud/index.html.twig" of admin "article":
 *         templates/<dir>/article/crud/index.html.twig  →  templates/<dir>/crud/index.html.twig  →  @AjroudAdmin/crud/index.html.twig
 *
 *     display of field "status" (type choice) of admin "article":
 *         Field::template()  →  templates/<dir>/article/field/status.html.twig
 *         →  templates/<dir>/field/choice.html.twig  →  @AjroudAdmin/field/choice.html.twig
 *
 * @internal
 */
final class TemplateResolver
{
    /** @var array<string, string> */
    private array $resolved = [];

    public function __construct(
        private readonly Environment $twig,
        private readonly AdminSettings $settings,
    ) {
    }

    /** A page or partial, optionally for one admin. */
    public function resolve(string $name, ?string $admin = null): string
    {
        return $this->first($this->candidates($name, $admin));
    }

    /** The template displaying a field's value on the list and detail pages. */
    public function resolveField(Field $field, string $admin): string
    {
        return $this->first($this->fieldCandidates($field, $admin));
    }

    /**
     * Every location checked for a page or partial, in order. Shown by admin:debug.
     *
     * @return list<string>
     */
    public function candidates(string $name, ?string $admin = null): array
    {
        $dir = trim($this->settings->templatesDir, '/');

        return [
            ...($admin !== null ? [\sprintf('%s/%s/%s', $dir, $admin, $name)] : []),
            \sprintf('%s/%s', $dir, $name),
            '@AjroudAdmin/' . $name,
        ];
    }

    /** @return list<string> */
    public function fieldCandidates(Field $field, string $admin): array
    {
        $dir = trim($this->settings->templatesDir, '/');

        return [
            ...($field->getTemplate() !== null ? [$field->getTemplate()] : []),
            \sprintf('%s/%s/field/%s.html.twig', $dir, $admin, $field->name),
            ...$this->candidates(\sprintf('field/%s.html.twig', $field->type->value)),
        ];
    }

    /** @param list<string> $candidates */
    private function first(array $candidates): string
    {
        $key = implode('|', $candidates);
        if (isset($this->resolved[$key])) {
            return $this->resolved[$key];
        }
        $loader = $this->twig->getLoader();
        foreach ($candidates as $candidate) {
            if ($loader->exists($candidate)) {
                return $this->resolved[$key] = $candidate;
            }
        }

        throw new \LogicException(\sprintf('No template found (tried: %s).', implode(', ', $candidates)));
    }
}
