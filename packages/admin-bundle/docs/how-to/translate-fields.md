---
title: Translate fields
summary: Edit translatable fields (Gedmo Translatable) as language tabs, choose the content languages, and use the rich-text editor.
applies_to: 0.1
related: [how-to/create-an-admin.md, reference/field-types.md, reference/configuration.md, reference/php-api.md]
---

# Translate fields

**Result:** every translatable field of a form has one tab per language (a dot marks the languages not translated yet); the detail page shows all languages; Arabic, Persian, Hebrew and Urdu inputs are written right-to-left.

## 1. Mark the fields as translatable

With [Gedmo Translatable](https://github.com/doctrine-extensions/DoctrineExtensions/blob/main/doc/translatable.md) (for example through StofDoctrineExtensionsBundle), mark the properties on the entity. Nothing else is needed in the admin: those fields get language tabs automatically.

<!-- example: src/Entity/Article.php -->
```php
<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Gedmo\Mapping\Annotation as Gedmo;
use Gedmo\Translatable\Translatable;
use Symfony\Component\Validator\Constraints as Assert;

// Title, summary and content are translated with Gedmo Translatable: the admin edits them as language tabs.
#[ORM\Entity]
class Article implements \Stringable, Translatable
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 255)]
    #[Assert\NotBlank]
    #[Gedmo\Translatable]
    private ?string $title = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    #[Gedmo\Translatable]
    private ?string $summary = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    #[Gedmo\Translatable]
    private ?string $content = null;

    #[ORM\Column(enumType: ArticleStatus::class)]
    private ArticleStatus $status = ArticleStatus::Draft;

    #[ORM\Column]
    private bool $featured = false;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $publishedAt = null;

    #[ORM\ManyToOne(inversedBy: 'articles')]
    private ?Category $category = null;

    /** Price of a sponsored article, in euros. */
    #[ORM\Column(nullable: true)]
    private ?float $price = null;

    /** Path of the cover image, relative to public/ (what FileStorage returns). */
    #[ORM\Column(length: 255, nullable: true)]
    private ?string $cover = null;

    public function __toString(): string
    {
        return (string) $this->title;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getTitle(): ?string
    {
        return $this->title;
    }

    public function setTitle(?string $title): static
    {
        $this->title = $title;

        return $this;
    }

    public function getSummary(): ?string
    {
        return $this->summary;
    }

    public function setSummary(?string $summary): static
    {
        $this->summary = $summary;

        return $this;
    }

    public function getContent(): ?string
    {
        return $this->content;
    }

    public function setContent(?string $content): static
    {
        $this->content = $content;

        return $this;
    }

    public function getStatus(): ArticleStatus
    {
        return $this->status;
    }

    public function setStatus(ArticleStatus $status): static
    {
        $this->status = $status;

        return $this;
    }

    public function isFeatured(): bool
    {
        return $this->featured;
    }

    public function setFeatured(bool $featured): static
    {
        $this->featured = $featured;

        return $this;
    }

    public function getPublishedAt(): ?\DateTimeImmutable
    {
        return $this->publishedAt;
    }

    public function setPublishedAt(?\DateTimeImmutable $publishedAt): static
    {
        $this->publishedAt = $publishedAt;

        return $this;
    }

    public function getPrice(): ?float
    {
        return $this->price;
    }

    public function setPrice(?float $price): static
    {
        $this->price = $price;

        return $this;
    }

    public function getCover(): ?string
    {
        return $this->cover;
    }

    public function setCover(?string $cover): static
    {
        $this->cover = $cover;

        return $this;
    }

    public function getCategory(): ?Category
    {
        return $this->category;
    }

    public function setCategory(?Category $category): static
    {
        $this->category = $category;

        return $this;
    }
}
```

The admin of this entity, [ArticleAdmin](../examples/src/Admin/ArticleAdmin.php), declares `title`, `summary` and `content` like any other field.

## 2. Choose the languages

The tabs follow `ajroud_admin.content_locales`, or the interface `locales` when it is not set:

```yaml
ajroud_admin:
    locales: [fr, en]              # interface languages
    content_locales: [fr, en, ar]  # languages of the content
```

The first tab is always the language stored in the entity's own columns: **Gedmo's default locale** (`stof_doctrine_extensions.default_locale`). The admin never changes it, so the admin and your site always agree on what the columns hold. The other tabs are stored as Gedmo translations.

## How it behaves

| Situation | Result |
|---|---|
| A translation tab left empty | No translation is stored (an existing one is deleted): your site shows the default language, or hides the content if it requires a translation |
| The interface is in English, the default locale is French | Lists, forms and detail pages still show the French columns; translations appear in their own tabs and on the detail page |
| A required field | Only the default-locale tab is required |
| Search on the list | It looks into the default-locale columns and into every translation of the searchable fields (records with a single integer or string id) |
| Text filters on the list | The same: the columns and every translation |

## Rich text

`$fields->richText('content')` edits HTML with [Tiptap](https://tiptap.dev) (headings, bold, italic, underline, strike, lists, quotes, links, undo). It works in translation tabs too. The HTML is cleaned when saved and when displayed by the `ajroud_admin.rich_text` sanitizer (Symfony HtmlSanitizer): scripts, styles and unknown attributes are removed. The editor's script loads only on pages that have a rich-text field; without JavaScript, the field stays a plain textarea.

## Another translation system

Implement `AjroudSoftwares\AdminBundle\Translation\TranslatableAdapter` ([PHP API](../reference/php-api.md)) and alias it:

```yaml
# config/services.yaml
AjroudSoftwares\AdminBundle\Translation\TranslatableAdapter: '@App\Translation\MyAdapter'
```

In `searchCondition()`, compare with `TextSearch::contains($query, $column, $parameter)`, so that translations are searched as the columns are ([search text](search-text.md)).

## Common mistakes

- **No tabs:** the property lacks `#[Gedmo\Translatable]`, or Gedmo's Translatable listener is not enabled (`stof_doctrine_extensions.orm.default.translatable: true`). Check with `bin/console admin:debug <admin>`.
- **Tabs in an unexpected order:** the first tab is Gedmo's default locale, whatever the order of `content_locales`.
- **A field should not be translated in the admin:** `->translatable(false)`.
