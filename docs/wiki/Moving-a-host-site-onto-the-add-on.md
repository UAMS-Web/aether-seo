A site that carried its own SEO fieldsets, head partials and crawler routes before the add-on existed can hand them to the add-on one piece at a time. The field handles are unchanged, so no stored value moves and the WordPress importer's mapping keeps working. The order below keeps every page rendering throughout: each step switches a consumer to the add-on's copy before the site's copy is removed.

## 1. Install the add-on

```bash
composer require uams-web/aether-seo
```

Publish its configuration only if a setting differs from the defaults (see [Configuration](Configuration.md)).

## 2. Switch each fieldset import to the `aether-seo::` namespace

In every blueprint and fieldset that imports one of the three SEO fieldsets, change the import to the namespaced handle:

```yaml
# before
- import: uamsweb_entry_seo_meta
- import: uamsweb_entry_seo_robots
- import: uamsweb_entry_sitemap
# after
- import: aether-seo::uamsweb_entry_seo_meta
- import: aether-seo::uamsweb_entry_seo_robots
- import: aether-seo::uamsweb_entry_sitemap
```

This includes blueprints and fieldsets shipped by other add-ons that import the site's copies: each changes its own import in its own release. Open an entry of each changed blueprint in the Control Panel and confirm the SEO fields still show their stored values.

## 3. Replace the head blocks with the add-on's partials

In the layout's `<head>`, replace the site's own title, description and social tags, canonical link and robots block with the partials (see [Adding the SEO tags to a layout](Adding-the-SEO-tags-to-a-layout.md)):

```antlers
{{ partial:aether-seo::title }}
{{ partial:aether-seo::seo_meta }}
{{ partial:aether-seo::canonical }}
{{ partial:aether-seo::robots }}
```

Compare the rendered `<head>` of a few entries before and after: an origin entry, a localization, an entry with *noindex* on, and a term archive page.

## 4. Remove the site's `/robots.txt` and `/sitemaps.xml` routes

The add-on registers each route only when the site has none of its own, so the site's route keeps answering until it is removed. Delete the site's route and controller for each; the add-on's then serves the path. For `/robots.txt` it reads the same `seo` global and `robots` field by default. Request both paths and confirm the bodies.

## 5. Remove the site's copies, last

Only once nothing imports the bare handles, delete the site's own fieldset files (`uamsweb_entry_seo_meta`, `uamsweb_entry_seo_robots`, `uamsweb_entry_sitemap`) and the head partials step 3 stopped including. Search the site and every installed add-on for a bare `import: uamsweb_entry_seo` or `import: uamsweb_entry_sitemap` first: a blueprint still importing a deleted fieldset fails to load.

The Control Panel blueprints for the `seo` global (the `robots.txt` rules) and the site-settings global (the [site-wide discourage toggle](Discouraging-search-engines-from-a-whole-site.md)) stay with the site.

## Order at a glance

| Step | Change | Safe because |
| --- | --- | --- |
| 1 | Install the add-on | Nothing uses it yet. |
| 2 | Switch fieldset imports | The handles match, so stored values read the same. |
| 3 | Switch the head partials | The site's partials stay on disk as a fallback. |
| 4 | Remove the site's routes | The add-on's routes register as soon as the site's are gone. |
| 5 | Delete the site's copies | Steps 2 to 4 left nothing using them. |
