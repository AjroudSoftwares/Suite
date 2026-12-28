---
title: Reuse images with the media library
summary: Keep every uploaded image in one library, choose from it in any image field, give images an alternative text, a credit and a licence, and see where each is used.
applies_to: 0.7
related: [how-to/upload-images.md, reference/twig-functions.md, reference/php-api.md, reference/console-commands.md]
---

# Reuse images with the media library

**Result:** an *Images* page in the menu, and a *Choose from the library* button beside every image field. The site shows each image with the text written once for it.

## 1. Turn it on

```yaml
# config/packages/ajroud_admin.yaml
ajroud_admin:
    media: true
```

Create the table (`admin_media`), then put the images your records already use into the library:

```bash
php bin/console doctrine:migrations:diff
php bin/console doctrine:migrations:migrate
php bin/console admin:media:index
```

Nothing changes in your entities or your `FileStorage`: a record still holds the value of the file.

## 2. Use it

- Images uploaded in a form go into the library when the record is saved. The *Images* page takes several files at once.
- Each image has an alternative text for every [content language](translate-fields.md), a credit and a licence. *Without alternative text* lists those still to write.
- Its page lists the records that use it.
- The page is for those who may create or edit records of an admin with an image field.

## 3. Show the texts on your site

<!-- example: templates/guide/show.html.twig -->
```twig
{# templates/guide/show.html.twig #}
<h1>{{ guide.title }}</h1>
{% for language in languages %}
    <link rel="alternate" hreflang="{{ language }}" href="{{ url('app_guide', {id: guide.id, _locale: language}) }}">
{% endfor %}
{% set image = admin_media(guide.cover) %}
{% if guide.cover %}
    <figure>
        <img src="{{ admin_upload_url(guide.cover) }}" alt="{{ image ? image.alt(app.request.locale) }}">
        {% if image and image.credit %}<figcaption>{{ image.credit }}{% if image.licence %} ({{ image.licence }}){% endif %}</figcaption>{% endif %}
    </figure>
{% endif %}
{{ admin_cite(guide.body, guide) }}
{{ admin_blocks(guide.extras, guide) }}
{% for source in admin_sources(guide) %}
    {% if loop.first %}<h2>Sources</h2><ol>{% endif %}
    <li id="source-{{ source.number }}" value="{{ source.number }}">
        {%- if source.url %}<a href="{{ source.url }}">{{ source }}</a>{% else %}{{ source }}{% endif -%}
    </li>
    {% if loop.last %}</ol>{% endif %}
{% endfor %}
<h2>Comments</h2>
{% if app.request.query.has('thanks') %}<p role="status">Thank you. Your comment appears once it is approved.</p>{% endif %}
{% for comment in comments %}
    <article class="comment"><strong>{{ comment.author }}</strong><p>{{ comment.text|nl2br }}</p></article>
{% endfor %}
<form method="post" action="{{ path('app_guide_comment', {id: guide.id, _locale: app.request.locale}) }}">
    <label>Name <input name="author" maxlength="100" required></label>
    <label>Comment <textarea name="text" maxlength="5000" required></textarea></label>
    <div hidden><label>Leave this empty <input name="website" tabindex="-1" autocomplete="off"></label></div>
    <button>Send</button>
</form>
```

In PHP, `MediaLibrary::of($file)` returns the same object. Code that imports images adds them with `MediaLibrary::add($file, $name)`.

## What happens to files

- An image of the library stays when records stop using it, also when they are deleted. Delete it on its own page.
- That page has a *Delete* button only while no record and no [old version](keep-revisions.md) uses the image.
- Turning the module off later brings back the rule of [image fields](upload-images.md): a file goes away with the last record that uses it. Files nobody uses at that moment stay in the storage.

## Limits

- Images only, of the types image fields accept.
- An image mentioned elsewhere, such as in the HTML of a rich text, is not counted as used.
- The texts belong to the image: they are the same everywhere it is shown.
- AI apps cannot upload or choose images.
