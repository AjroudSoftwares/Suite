<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Tools;

use AjroudSoftwares\AdminBundle\AjroudAdminBundle;
use AjroudSoftwares\AdminBundle\Field\Field;
use AjroudSoftwares\AdminBundle\Field\FieldType;
use AjroudSoftwares\AdminBundle\Resource\ResourceMetadata;
use AjroudSoftwares\AdminBundle\Mcp\McpRouteLoader;
use AjroudSoftwares\AdminBundle\Routing\AdminRouteLoader;
use AjroudSoftwares\AdminBundle\Routing\ModuleRoutes;
use Symfony\Component\Config\Definition\ConfigurationInterface;
use Symfony\Component\Config\Definition\Dumper\YamlReferenceDumper;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\ConfigurationExtensionInterface;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;
use Symfony\Component\Yaml\Yaml;

/**
 * Builds the generated documentation and validates the hand-written pages (run by bin/docs-generate).
 *
 * - every page has front matter: title, summary (one line, used by llms.txt), applies_to, related (existing pages);
 * - `<!-- example: path -->` followed by a fenced block: the block is replaced by docs/examples/<path>;
 * - generated pages: reference/configuration.md, routes.md, twig-blocks.md, translation-keys.md;
 * - generated indexes: docs/index.md, llms.txt, llms-full.txt.
 *
 * @internal not part of the bundle's API (lives outside src/)
 */
final class DocsGenerator
{
    /** Order of the sections in docs/index.md and llms.txt. */
    private const array SECTIONS = [
        'getting-started' => 'Getting started',
        'how-to' => 'How-to guides',
        'reference' => 'Reference',
        'concepts' => 'Concepts',
        'decisions' => 'Decisions (ADRs)',
    ];

    /** Pages written by this class. */
    private const array GENERATED = [
        'docs/reference/configuration.md',
        'docs/reference/routes.md',
        'docs/reference/twig-blocks.md',
        'docs/reference/translation-keys.md',
        'docs/reference/field-types.md',
        'docs/reference/field-options.md',
    ];

    /** Templates whose @block lines are public API. */
    private const array DOCUMENTED_TEMPLATES = ['layout.html.twig', '_topbar.html.twig', 'dashboard.html.twig', 'crud/index.html.twig', 'crud/form.html.twig', 'crud/detail.html.twig', 'publishing/history.html.twig'];

    private const string INTRO = 'Admin generator for Symfony 8: Bootstrap 5.3, dark mode, right-to-left, multilingual, no satellite bundles. Admin pages are described by small PHP classes; the bundle renders them with overridable Twig templates.';

    /** @var list<string> */
    private array $errors = [];

    public function __construct(private readonly string $root)
    {
    }

    /**
     * Computes every generated or synchronised file.
     *
     * @return array<string, string> path relative to the bundle root => expected content
     */
    public function build(): array
    {
        $this->errors = [];
        $files = [
            'docs/reference/configuration.md' => $this->configurationPage(),
            'docs/reference/routes.md' => $this->routesPage(),
            'docs/reference/twig-blocks.md' => $this->twigBlocksPage(),
            'docs/reference/translation-keys.md' => $this->translationKeysPage(),
            'docs/reference/field-types.md' => $this->fieldTypesPage(),
            'docs/reference/field-options.md' => $this->fieldOptionsPage(),
        ];
        $pages = [];
        foreach ($this->markdownFiles() as $path) {
            $content = $files[$path] ?? $this->read($path);
            $synced = $this->syncExamples($path, $content);
            if ($synced !== $content || isset($files[$path])) {
                $files[$path] = $synced;
            }
            $pages[$path] = $this->frontMatter($path, $synced);
        }
        foreach ($pages as $path => $meta) {
            foreach ($meta['related'] as $related) {
                if (!isset($pages['docs/' . $related])) {
                    $this->errors[] = \sprintf('%s: related page "%s" does not exist.', $path, $related);
                }
            }
        }
        $ordered = $this->ordered($pages);
        $files['docs/index.md'] = $this->indexPage($ordered);
        $files['llms.txt'] = $this->llmsTxt($ordered);
        $files['llms-full.txt'] = $this->llmsFull($ordered);

        return $files;
    }

    /** @return list<string> */
    public function errors(): array
    {
        return $this->errors;
    }

    // ---- Pages generated from the code ---------------------------------------------------------------------------

    private function configurationPage(): string
    {
        $extension = (new AjroudAdminBundle())->getContainerExtension();
        $configuration = $extension instanceof ConfigurationExtensionInterface ? $extension->getConfiguration([], new ContainerBuilder()) : null;
        if (!$configuration instanceof ConfigurationInterface) {
            throw new \LogicException('The bundle extension must expose its configuration.');
        }
        $yaml = str_replace(' # Resolved at compile time', '', (new YamlReferenceDumper())->dump($configuration)); // a comment Symfony 8.2 adds

        return $this->generated('Configuration', 'Every ajroud_admin configuration key with its default value and meaning.', ['getting-started/installation.md', 'how-to/customize-theme.md'])
            . "# Configuration\n\nAll keys of `config/packages/ajroud_admin.yaml`, with their default values. Generated from `AjroudAdminBundle::configure()`.\n\n"
            . "```yaml\n" . rtrim($yaml) . "\n```\n";
    }

    private function routesPage(): string
    {
        $rows = '';
        // The dashboard, then the routes of a sample admin named "{name}" (every admin gets the same five).
        $routes = new RouteCollection();
        $routes->add(AdminRouteLoader::DASHBOARD, new Route('/', methods: ['GET']));
        $routes->add(AdminRouteLoader::WIDGET, new Route('/widget/{name}', methods: ['GET']));
        $routes->addCollection(AdminRouteLoader::routesFor(new ResourceMetadata('{name}', \stdClass::class, '', '', null, null, null, 0, '')));
        foreach ($routes->all() as $name => $route) {
            $rows .= \sprintf("| `%s` | `%s` | %s |\n", $name, $route->getPath(), implode(', ', $route->getMethods()) ?: 'any');
        }

        $mcp = '';
        $loaded = McpRouteLoader::serverRoutes('/mcp');
        foreach ($loaded->all() as $name => $route) {
            $mcp .= \sprintf("| `%s` | `%s` | %s |\n", $name, $route->getPath(), implode(', ', $route->getMethods()) ?: 'any');
        }

        $publishing = '';
        $sample = new ResourceMetadata('{name}', \stdClass::class, '', '', null, null, null, 0, '');
        foreach (ModuleRoutes::of('publishing', $sample)->all() as $name => $route) {
            $publishing .= \sprintf("| `%s` | `%s` | %s |\n", $name, $route->getPath(), implode(', ', $route->getMethods()));
        }

        return $this->generated('Routes', 'Names and paths of the routes the bundle registers, relative to the prefix chosen by the app.', ['getting-started/installation.md'])
            . "# Routes\n\nPaths are relative to the prefix of the `ajroud_admin` route import (for example `/admin`). Every admin gets the five routes shown for `{name}`: its name from `#[AsAdmin]`, with dashes turned into underscores in route names (`feed-category` → `ajroud_admin_feed_category_index`). Generated from `AdminRouteLoader`.\n\n"
            . "| Name | Path | Methods |\n|---|---|---|\n" . $rows
            . "\n## MCP module\n\nOnly with `ajroud_admin.mcp` enabled ([Connect AI apps](../how-to/connect-ai-apps.md)), from the `ajroud_admin_mcp` route import; the path of the server is `ajroud_admin.mcp.path`. The *AI apps* page (`ajroud_admin_mcp_apps`, below the admin's prefix) comes with the `ajroud_admin` import.\n\n| Name | Path | Methods |\n|---|---|---|\n" . $mcp
            . "\n## Publishing module\n\nOnly with `ajroud_admin.publishing: true` ([Publish content](../how-to/publish-content.md)), in the `ajroud_admin` import.\n\n| Name | Path | Methods |\n|---|---|---|\n" . $publishing;
    }

    private function twigBlocksPage(): string
    {
        $out = $this->generated('Twig blocks', 'Public blocks of the layout and the CRUD pages, the extension points for overriding a page.', ['how-to/override-templates.md', 'concepts/template-resolution.md'])
            . "# Twig blocks\n\nBlocks you can override from a template that extends a bundle page. Generated from the `@block` lines in the templates' comments; these blocks are public API (semantic versioning).\n";
        foreach (self::DOCUMENTED_TEMPLATES as $template) {
            preg_match_all('/@block\s+(\w+):\s*(.+?)\s*(?:-?#\}|$)/m', $this->read('templates/' . $template), $matches, \PREG_SET_ORDER);
            $out .= \sprintf("\n## `%s`\n\n| Block | Purpose |\n|---|---|\n", $template);
            foreach ($matches as $match) {
                $out .= \sprintf("| `%s` | %s |\n", $match[1], str_replace('|', '\|', $match[2]));
            }
        }

        return $out;
    }

    private function fieldTypesPage(): string
    {
        $rows = '';
        foreach (FieldType::cases() as $type) {
            $form = $type->formType();
            $rows .= \sprintf(
                "| `%s` | `\$fields->%s()` | %s | %s | %s | `field/%s.html.twig` |\n",
                $type->value,
                lcfirst($type->name),
                $type->description(),
                $form !== null ? '`' . (new \ReflectionClass($form))->getShortName() . '`' : '—',
                $type->filterDescription(),
                $type->value,
            );
        }

        return $this->generated('Field types', 'Every field type: what it shows, its form input, how it filters, its template, and how types are guessed from Doctrine.', ['how-to/create-an-admin.md', 'reference/field-options.md', 'reference/admin-class.md'])
            . "# Field types\n\nGenerated from `FieldType`. The display template is resolved as described in [template resolution](../concepts/template-resolution.md).\n\n"
            . "| Type | Declare with | Shows | Form input | Filter | Template |\n|---|---|---|---|---|---|\n" . $rows
            . "\n## Guessing\n\nA field added without a type (`\$fields->add('name')`), and every field of `\$fields->guess()` (the default when `fields()` is not overridden), gets its type from the Doctrine mapping:\n\n"
            . "| Mapping | Type |\n|---|---|\n"
            . "| identifier | `id` (hidden in forms) |\n"
            . "| `enumType` column | `choice` with the enum's cases |\n"
            . "| `string` named `*email*` / `*url`, `*link`, `*website` / other | `email` / `url` / `text` |\n"
            . "| `text` | `textarea` (hidden in the list) |\n"
            . "| `integer`, `smallint`, `bigint` / `decimal`, `float` | `integer` / `number` |\n"
            . "| `boolean` | `boolean` |\n"
            . "| `date*` / `datetime*` | `date` / `datetime` (`createdAt`, `updatedAt`, `deletedAt` are hidden in forms) |\n"
            . "| many-to-one, one-to-one | `relation` |\n"
            . "| many-to-many, one-to-many (owning side) | `relation` with `multiple()`, hidden in the list |\n"
            . "| inverse side of a relation, `json`, binary | not guessed: declare it explicitly |\n\n"
            . "A field is required in forms when its column is not nullable (booleans never are).\n";
    }

    private function fieldOptionsPage(): string
    {
        $rows = '';
        foreach ((new \ReflectionClass(Field::class))->getMethods(\ReflectionMethod::IS_PUBLIC) as $method) {
            $doc = (string) $method->getDocComment();
            if ($method->isStatic() || $method->isConstructor() || str_contains($doc, '@internal') || preg_match('/^(get|is)[A-Z]/', $method->getName())) {
                continue;
            }
            $parameters = array_map(static function (\ReflectionParameter $p): string {
                $value = $p->isDefaultValueAvailable() ? $p->getDefaultValue() : null;
                $default = !$p->isDefaultValueAvailable() ? '' : ' = ' . match (true) {
                    $value === [] => '[]',
                    $value === null => 'null',
                    \is_bool($value) => $value ? 'true' : 'false',
                    default => var_export($value, true),
                };

                return (string) $p->getType() . ' $' . $p->getName() . $default;
            }, $method->getParameters());
            preg_match('#/\*\*\s*(?:\*\s*)?(.+?)(?:\s*\*/|\n\s*\*\s*(?:@|\n))#s', $doc, $summary);
            $cell = static fn (string $text): string => str_replace('|', '\|', $text); // a pipe would end the table cell
            $rows .= \sprintf("| `%s(%s)` | %s |\n", $method->getName(), $cell(implode(', ', $parameters)), $cell(trim((string) preg_replace('/\s*\n\s*\*\s*/', ' ', $summary[1] ?? ''))));
            if (($summary[1] ?? '') === '') {
                $this->errors[] = \sprintf('src/Field/Field.php: %s() needs a docblock summary (it documents the option).', $method->getName());
            }
        }

        return $this->generated('Field options', 'Every method available on a field in fields(): label, help, visibility per page, sorting, search, filters, choices, templates, form type.', ['how-to/create-an-admin.md', 'reference/field-types.md'])
            . "# Field options\n\nMethods chained on a field in `Admin::fields()`, for example `\$fields->text('title')->label('Headline')->filterable()`. Generated from the docblocks of `Field`.\n\n"
            . "| Method | Effect |\n|---|---|\n" . $rows
            . "\nIn templates, read a field with its getters (`field.isSortable()`, `field.getChoices()`): `field.sortable` would call the method `sortable()` above.\n";
    }

    private function translationKeysPage(): string
    {
        $catalogues = [];
        foreach (glob($this->root . '/translations/AjroudAdmin.*.yaml') ?: [] as $file) {
            $locale = explode('.', basename($file))[1];
            $catalogues[$locale] = $this->flatten((array) Yaml::parseFile($file));
        }
        ksort($catalogues);
        $reference = $catalogues['en'] ?? [];
        foreach ($catalogues as $locale => $messages) {
            foreach (array_diff_key($reference, $messages) as $key => $_) {
                $this->errors[] = \sprintf('translations/AjroudAdmin.%s.yaml: missing key "%s".', $locale, $key);
            }
            foreach (array_diff_key($messages, $reference) as $key => $_) {
                $this->errors[] = \sprintf('translations/AjroudAdmin.%s.yaml: key "%s" is not in the English file.', $locale, $key);
            }
        }
        $rows = '';
        foreach ($reference as $key => $message) {
            $rows .= \sprintf("| `%s` | %s |\n", $key, str_replace('|', '\|', $message));
        }

        return $this->generated('Translation keys', 'Every message of the admin interface (domain AjroudAdmin), to translate or override.', ['how-to/override-templates.md'])
            . "# Translation keys\n\nDomain `AjroudAdmin`. Shipped languages: " . implode(', ', array_map(static fn (string $l): string => '`' . $l . '`', array_keys($catalogues)))
            . ". Override a message by defining the same key in `translations/AjroudAdmin.<locale>.yaml` of your app. Generated from the English file.\n\n"
            . "| Key | English |\n|---|---|\n" . $rows;
    }

    // ---- Examples, front matter, indexes ---------------------------------------------------------------------

    private function syncExamples(string $path, string $content): string
    {
        return (string) preg_replace_callback(
            // The block may be empty, and never extends past its own closing fence.
            '/<!-- example: (\S+) -->\n```(\w*)\n(?:(?!```)[\s\S])*```/',
            function (array $m) use ($path): string {
                $file = $this->root . '/docs/examples/' . $m[1];
                if (!is_file($file)) {
                    $this->errors[] = \sprintf('%s: example "%s" does not exist.', $path, $m[1]);

                    return $m[0];
                }

                return \sprintf("<!-- example: %s -->\n```%s\n%s\n```", $m[1], $m[2], rtrim(str_replace("\r\n", "\n", (string) file_get_contents($file))));
            },
            $content,
        );
    }

    /** @return array{title: string, summary: string, related: list<string>, body: string} */
    private function frontMatter(string $path, string $content): array
    {
        $meta = ['title' => '', 'summary' => '', 'related' => [], 'body' => $content];
        if (!preg_match('/\A---\n(.*?)\n---\n(.*)\z/s', $content, $m)) {
            $this->errors[] = $path . ': missing front matter (--- title / summary / applies_to / related ---).';

            return $meta;
        }
        $data = (array) Yaml::parse($m[1]);
        foreach (['title', 'summary', 'applies_to'] as $key) {
            // applies_to: 0.1 is parsed as a number, which is fine.
            if (!\is_scalar($data[$key] ?? null) || (string) $data[$key] === '') {
                $this->errors[] = \sprintf('%s: front matter "%s" is required.', $path, $key);
            }
        }
        $summary = \is_string($data['summary'] ?? null) ? $data['summary'] : '';
        if (mb_strlen($summary) > 200 || str_contains($summary, "\n")) {
            $this->errors[] = $path . ': summary must be one line of at most 200 characters.';
        }
        $related = $data['related'] ?? [];

        return [
            'title' => \is_string($data['title'] ?? null) ? $data['title'] : '',
            'summary' => $summary,
            'related' => \is_array($related) ? array_values(array_filter($related, \is_string(...))) : [],
            'body' => ltrim($m[2]),
        ];
    }

    /**
     * @param array<string, array{title: string, summary: string, related: list<string>, body: string}> $pages
     *
     * @return array<string, list<array{path: string, title: string, summary: string, body: string}>>
     */
    private function ordered(array $pages): array
    {
        $sections = array_fill_keys(array_keys(self::SECTIONS), []);
        ksort($pages);
        foreach ($pages as $path => $meta) {
            $section = explode('/', substr($path, \strlen('docs/')))[0];
            if (!isset($sections[$section])) {
                if ($path !== 'docs/index.md') {
                    $this->errors[] = \sprintf('%s: pages live in one of docs/%s/.', $path, implode('/, docs/', array_keys(self::SECTIONS)));
                }
                continue;
            }
            $sections[$section][] = ['path' => $path, 'title' => $meta['title'], 'summary' => $meta['summary'], 'body' => $meta['body']];
        }

        return $sections;
    }

    /** @param array<string, list<array{path: string, title: string, summary: string, body: string}>> $sections */
    private function indexPage(array $sections): string
    {
        $out = "---\ntitle: Documentation map\nsummary: Every page of the documentation, by kind, with a one-line summary.\napplies_to: 0.1\nrelated: []\ngenerated: true\n---\n\n"
            . "<!-- Generated by bin/docs-generate: do not edit. -->\n# Documentation map\n\n" . self::INTRO . "\n";
        foreach ($sections as $section => $pages) {
            $out .= "\n## " . self::SECTIONS[$section] . "\n\n";
            foreach ($pages as $page) {
                $out .= \sprintf("- [%s](%s): %s\n", $page['title'], substr($page['path'], \strlen('docs/')), $page['summary']);
            }
        }

        return $out;
    }

    /** @param array<string, list<array{path: string, title: string, summary: string, body: string}>> $sections */
    private function llmsTxt(array $sections): string
    {
        $out = "# AjroudSoftwares Admin Bundle\n\n> " . self::INTRO . "\n\n"
            . "Working on the bundle itself: read AGENTS.md first. Using it in an app: pick a page below; every example is a complete file that the test suite runs. Everything in one file: llms-full.txt.\n";
        foreach ($sections as $section => $pages) {
            $out .= "\n## " . self::SECTIONS[$section] . "\n\n";
            foreach ($pages as $page) {
                $out .= \sprintf("- [%s](%s): %s\n", $page['title'], $page['path'], $page['summary']);
            }
        }

        return $out;
    }

    /** @param array<string, list<array{path: string, title: string, summary: string, body: string}>> $sections */
    private function llmsFull(array $sections): string
    {
        $out = "# AjroudSoftwares Admin Bundle: full documentation\n\n> " . self::INTRO . "\n";
        foreach ($sections as $pages) {
            foreach ($pages as $page) {
                $body = (string) preg_replace('/^<!-- Generated by bin\/docs-generate: do not edit\. -->\n/m', '', $page['body']);
                $out .= "\n\n<!-- source: " . $page['path'] . " -->\n\n" . rtrim($body) . "\n";
            }
        }

        return $out;
    }

    // ---- Helpers ---------------------------------------------------------------------------------------------

    /** @param list<string> $related */
    private function generated(string $title, string $summary, array $related): string
    {
        // JSON strings are valid YAML and survive colons in the text.
        $quote = static fn (string $text): string => (string) json_encode($text, \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES);

        return "---\ntitle: " . $quote($title) . "\nsummary: " . $quote($summary) . "\napplies_to: 0.1\nrelated: [" . implode(', ', $related) . "]\ngenerated: true\n---\n\n"
            . "<!-- Generated by bin/docs-generate: do not edit. -->\n";
    }

    /** @return list<string> */
    private function markdownFiles(): array
    {
        $files = [];
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->root . '/docs', \FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            \assert($file instanceof \SplFileInfo);
            $path = str_replace('\\', '/', substr($file->getPathname(), \strlen($this->root) + 1));
            if ($file->getExtension() === 'md' && !str_starts_with($path, 'docs/examples/')) {
                $files[] = $path;
            }
        }
        foreach (self::GENERATED as $generated) {
            if (!\in_array($generated, $files, true)) {
                $files[] = $generated;
            }
        }
        sort($files);

        return array_values(array_filter($files, static fn (string $f): bool => $f !== 'docs/index.md'));
    }

    private function read(string $path): string
    {
        $file = $this->root . '/' . $path;

        return is_file($file) ? str_replace("\r\n", "\n", (string) file_get_contents($file)) : '';
    }

    /**
     * @param array<mixed> $tree
     *
     * @return array<string, string>
     */
    private function flatten(array $tree, string $prefix = ''): array
    {
        $flat = [];
        foreach ($tree as $key => $value) {
            if (\is_array($value)) {
                $flat += $this->flatten($value, $prefix . $key . '.');
            } elseif (\is_scalar($value)) {
                $flat[$prefix . $key] = (string) $value;
            }
        }

        return $flat;
    }
}
