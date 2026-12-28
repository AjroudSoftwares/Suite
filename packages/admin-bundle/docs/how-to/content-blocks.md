---
title: Add content blocks
summary: Give editors quotes, callouts and references beside rich text, in the order they choose, and add your own kinds of block.
applies_to: 0.7
related: [how-to/cite-sources.md, how-to/override-templates.md, reference/field-types.md, reference/twig-functions.md, reference/php-api.md]
---

# Add content blocks

**Result:** under the text of a guide, editors add, move and remove a quote, a callout, a reference or a list of steps, and the site shows each with its own template.

## 1. Add the field

The property is a nullable text column; it holds the blocks as JSON. It can be translatable: each language then has its own blocks.

<!-- example: src/Admin/GuideAdmin.php -->
```php
<?php

declare(strict_types=1);

namespace App\Admin;

use AjroudSoftwares\AdminBundle\Attribute\AsAdmin;
use AjroudSoftwares\AdminBundle\Block\BlockType;
use AjroudSoftwares\AdminBundle\Config\AdminConfig;
use AjroudSoftwares\AdminBundle\Field\Fields;
use AjroudSoftwares\AdminBundle\Resource\Admin;
use App\Entity\Guide;

#[AsAdmin(Guide::class, label: 'Guides', singular: 'guide', icon: 'bi:journal-text', group: 'Content')]
final class GuideAdmin extends Admin
{
    public function fields(Fields $fields): void
    {
        $fields->id();
        $fields->text('title');
        $fields->choice('status', []); // where the state is shown; only the workflow changes it
        $fields->integer('minutes')->editableInList();
        $fields->image('cover');
        $fields->richText('body');
        $fields->blocks('extras', [...BlockType::builtIn(), new BlockType('steps', 'Steps', ['items' => BlockType::LONG_TEXT], ['items' => 'One step per line'])]);
    }

    public function configure(AdminConfig $config): void
    {
        $config->defaultSort('id', 'ASC')->importable();
        // Draft, in review, approved, published; English can be online while Arabic is still a draft.
        $config->publishing('status')->perLanguage()->schedulable();
        $config->revisions(keep: 20);
        $config->sources(); // texts cite them with [^1]
        $config->comments(); // the team discusses the text in the admin
        $config->siteSearch(['title', 'body', 'extras']); // only what is published, in each language
        $config->safeEditing(); // keeps unsaved text, and two writers from overwriting each other
        $config->preview('app_guide', static fn (Guide $guide, string $locale): array => ['id' => $guide->getId(), '_locale' => $locale]);
    }
}
```

`$fields->blocks('extras')` alone offers the built-in types:

| Type | Inputs |
|---|---|
| `text` | `html`: formatted text |
| `quote` | `text`, `author`, `source` |
| `callout` | `kind` (`note`, `tip`, `warning`), `title`, `text` |
| `reference` | `title`, `url`, `text` |

## 2. Show them on your site

```twig
{{ admin_blocks(guide.extras) }}
{{ admin_blocks(guide.extras, guide) }} {# with links to the sources of the guide #}
```

The blocks have classes (`block`, `block-quote`, `block-callout-warning`…) and no style: write yours.

## 3. Add your own type

Give it a name, a label and its inputs, as `steps` above, and write its template, `templates/admin/blocks/<name>.html.twig`. It receives `block`, with the inputs that were filled:

<!-- example: templates/admin/blocks/steps.html.twig -->
```twig
{# templates/admin/blocks/steps.html.twig #}
<ol class="block block-steps">
    {% for step in block.items|default('')|split('\n')|filter(step => step|trim) %}<li>{{ step|trim }}</li>{% endfor %}
</ol>
```

A template with the name of a built-in type replaces it. Without a template, a block is not shown.

## Good to know

- What is saved is cleaned on the server: unknown types are refused, unknown inputs and empty blocks dropped, formatted text sanitized, and addresses must start with `https://`, `http://` or `/`.
- Blocks of a type you removed stay visible in the form as "a type that no longer exists", so nobody loses them by accident; the form is refused until they are removed or the type is back.
- Without JavaScript the form shows the JSON.
- AI apps receive the types and their inputs in the description of the field.
