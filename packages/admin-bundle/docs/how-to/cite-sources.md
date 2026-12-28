---
title: Cite sources
summary: Give any record a list of sources, cite them in its texts with [^1], and refuse to publish while one is missing.
applies_to: 0.7
related: [how-to/publish-content.md, how-to/connect-ai-apps.md, reference/twig-functions.md, reference/php-api.md]
---

# Cite sources

**Result:** each guide has its numbered sources, its text links to them, and a guide that still says `[source?]` cannot go online.

## 1. Turn it on

```yaml
# config/packages/ajroud_admin.yaml
ajroud_admin:
    sources: true
```

```php
$config->sources();                 // a Sources card on the record's page
// $config->sources(required: true);   // and no publication without at least one
```

Create the table (`admin_source`):

```bash
php bin/console doctrine:migrations:diff
php bin/console doctrine:migrations:migrate
```

## 2. Cite

Add a source on the record's page: title, author, publisher, date, place in the source, web address. It gets a number. In any long text, in any language, `[^1]` cites the source 1. Where a source is still to be found, write `[source?]`.

The page lists what is wrong: a citation of a source that does not exist, a `[source?]` that is left, no source when one is required. A source that is still cited cannot be deleted.

With a [workflow](publish-content.md), a record with one of these problems is not published: neither with the button nor at a [planned time](schedule-publishing.md). Only the texts of the language being published count. Without a workflow, the page warns and nothing is refused.

## 3. Show them on your site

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

`admin_cite()` cleans the rich text and turns the marks into links to `#source-1`; marks without a source, and `[source?]`, disappear. For another output, such as a feed or an API, use the service [`Sources`](../reference/php-api.md).

## AI apps

[Connected apps](connect-ai-apps.md) that may read the admin get `<admin>_sources`; those that may write drafts also get `<admin>_add_source`, only for a record that is not public. The tool tells them to write `[source?]` rather than invent a source. Nothing can check that a source exists: a person does.

## Limits

- Sources belong to the record, not to a language.
- They are not part of the [history](keep-revisions.md), and changing one does not wait for approval: on something published, only those who may publish can.
- A list of sources is not shared between records.
