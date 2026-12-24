By the end of this page a layout's `<head>` will carry the document title, the meta description, the Open Graph and Twitter card tags and the canonical URL, all chosen from the entry being rendered.

It assumes the add-on is installed (see [Installation (README)](https://github.com/UAMS-Web/aether-seo#installation)) in a Statamic site with an Antlers layout.

## 1. Include the partials in the head

Add the four partials inside `<head>`, in place of any `<title>`, description, social or canonical tags the layout writes itself:

```antlers
<head>
    <meta charset="utf-8">
    {{ partial:aether-seo::title }}
    {{ partial:aether-seo::seo_meta }}
    {{ partial:aether-seo::canonical }}
</head>
```

Open any entry. The page source now has a `<title>`, a `<meta name="description">` when the entry has an `excerpt`, the `og:` and `twitter:` tags, and a `<link rel="canonical">` pointing at the entry's own URL.

**Note:** none of the partials writes a robots tag or an analytics snippet, so keep those where they are.

## 2. Import the SEO fieldsets into a blueprint

So that editors can set a canonical override or point a translation at its origin, import the fieldsets into an entry blueprint:

```yaml
- import: aether-seo::uamsweb_entry_seo_meta
- import: aether-seo::uamsweb_entry_seo_robots
- import: aether-seo::uamsweb_entry_sitemap
```

Edit an entry. The *Canonical URL* field (`robots_canonical_meta`) now appears; set it to `https://www.uams.edu/about`, save, and the page's `<link rel="canonical">` carries that address.

## 3. Point the tags at your own fields, if they differ

The description and social image come from `excerpt` and `featured_image_16_9` by default. A site whose fields are named differently lists its own in `config/aether-seo.php`:

```php
'head' => [
    'description' => ['summary', 'excerpt'],
    'image' => ['hero_image'],
],
```

Reload the entry. The description now comes from `summary` when it is set.

## Go further

- [Registering a document title formula](Registering-a-document-title-formula.md): a composed `<title>` for one collection.
- [Adding a canonical URL source](Adding-a-canonical-URL-source.md): a canonical rule from another add-on.
- [Configuration](Configuration.md): every key the partials read.
