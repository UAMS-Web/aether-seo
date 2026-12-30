What a site administrator or developer sets up once, so that editors only have to fill in fields. Each section points at the page that holds the detail.

## Configuration

Every setting lives in `config/aether-seo.php`. Publish it to the host to change one:

```bash
php artisan vendor:publish --tag=aether-seo-config
```

A published file that leaves a key out takes the add-on's default for it, section by section. The sections:

| Section | What it decides |
| --- | --- |
| [`head`](Configuration.md#head) | The fields the description, social image and keywords come from. |
| [`canonical`](Configuration.md#canonical) | The override field and the origin toggle the canonical URL reads. |
| [`robots`](Configuration.md#robots) | The global set and field of the site-wide "discourage search engines" toggle, and the `/robots.txt` route and its rules. |
| [`titles`](Configuration.md#titles) | The `<title>` of a term archive page: its heading phrase per taxonomy, the collections that stand in for term archives, and the separator before the site name. |
| [`sitemap`](Configuration.md#sitemap) | The `/sitemaps.xml` route, the collections Sitemapamic lists, and the gate each collection's entries pass. |
| [`audit`](Configuration.md#audit) | What `seo:audit` reads and the limits it checks against. |

## Extension points

Three behaviors are open to another add-on, each registered from that add-on's service provider:

- **Document titles.** A collection can compose its `<title>` from more than its stored title, kept unique across entries. See [Registering a document title formula](Registering-a-document-title-formula.md).
- **Canonical sources.** An add-on can name an entry's canonical from its own fields; its source runs after the editor's override and before the origin entry. See [Adding a canonical URL source](Adding-a-canonical-URL-source.md) and, for editors, [Choosing the canonical URL for an entry](Choosing-the-canonical-URL-for-an-entry.md).
- **Sitemap inclusion.** An add-on can decide which of a collection's entries a sitemap lists, in place of the configured gate. See [Registering a sitemap inclusion rule](Registering-a-sitemap-inclusion-rule.md).

## The metadata audit

`php please seo:audit` reads every published entry with a URL and reports missing, placeholder, duplicated and badly sized descriptions and titles, and every page with *noindex* on. It saves nothing, so it is safe to run on a live site:

```bash
php please seo:audit --collection=pages --site=default --format=csv > audit.csv
```

Its options, formats and exit codes are in [Tags, partials and fieldsets](Tags-partials-and-fieldsets.md#console-command); its limits are under [`audit`](Configuration.md#audit).

## PDFs and images of a hidden site

A site with *Discourage search engines* on also needs a web server rule for its files, and `php please seo:noindex-markers` after a deployment. See [Discouraging search engines from a whole site](Discouraging-search-engines-from-a-whole-site.md#pdfs-images-and-other-files).

## Sitemapamic

[Sitemapamic](https://github.com/mitydigital/statamic-sitemapamic) serves each site's `sitemap.xml`; the add-on serves the index across sites at `/sitemaps.xml` and fills Sitemapamic's settings once the application has booted:

- `collections` from [`sitemap.collections`](Configuration.md#sitemap), with no wildcard, so a collection added later is listed only once it is added there;
- no taxonomy archives;
- no `changefreq` or `priority`;
- the `include` mapping to the `meta_include_in_xml_sitemap` computed, which applies the inclusion gate.

A host that publishes its own `config/sitemapamic.php` keeps every key it sets. The one exception is the `include` mapping, which is added to a `mappings` key that does not name its own. After changing either file, clear Sitemapamic's cache with `php please sitemapamic:clear`.

## Moving a host onto the add-on

A site that carried its own copies of these fields, partials and routes moves onto the add-on in the order [Moving a host site onto the add-on](Moving-a-host-site-onto-the-add-on.md) gives.
