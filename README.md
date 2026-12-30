# Aether SEO

A Statamic add-on for the SEO layer of Aether sites: the SEO fields on entries, the meta description, Open Graph and Twitter card tags, canonical URLs, per-entry meta robots, the document title registry, `robots.txt`, the cross-site sitemap index and a metadata audit command.

The add-on is new. So far it registers its service provider, its configuration and its view and fieldset namespaces, serves the SEO entry fieldsets and renders the document title, the meta description, Open Graph and Twitter card tags, the canonical URL and the meta robots tag, serves `robots.txt` and the cross-site sitemap index, sets Sitemapamic's defaults, and audits the metadata entries ship; the rest of the SEO code moves into it from the UAMS site in the tickets listed in [the issue tracker](https://github.com/UAMS-Web/aether-seo/issues).

## What this add-on owns

This add-on owns the metadata a page carries about itself and the files that tell crawlers what a site holds: the SEO fields on entries, the head tags, document titles, canonical URLs, meta robots, `robots.txt`, the sitemaps and the metadata audit.

Two neighbors keep their own concerns, and this add-on does not duplicate them:

- [aether-schema](https://github.com/UAMS-Web/aether-schema) owns structured data: the JSON-LD a page carries.
- [aether-redirects](https://github.com/UAMS-Web/aether-redirects) owns redirects: where an old or moved URL sends a visitor.

## SEO fields on entries

The add-on serves the three fieldsets an entry blueprint imports for its SEO fields, under the `aether-seo::` namespace:

| Fieldset | Fields |
| --- | --- |
| `aether-seo::uamsweb_entry_seo_meta` | `canonical_from_origin` |
| `aether-seo::uamsweb_entry_seo_robots` | `robots_index_meta`, `robots_follow_meta`, `robots_odp_meta`, `robots_imageindex_meta`, `robots_archive_meta`, `robots_snippet_meta`, `robots_canonical_meta` |
| `aether-seo::uamsweb_entry_sitemap` | `include_in_xml_sitemap` |

The field handles are the ones the UAMS site's own copies use, so values already stored on entries and the WordPress importer's field mapping keep working. To use the add-on's copy, a blueprint changes its import to the namespaced handle:

```yaml
# before
- import: uamsweb_entry_seo_meta
# after
- import: aether-seo::uamsweb_entry_seo_meta
```

The site keeps its own bare-handle copies until every add-on that imports them has switched.

## Description, Open Graph and Twitter card tags

A layout includes the tags in its `<head>`:

```antlers
{{ partial:aether-seo::seo_meta }}
```

The partial writes the meta description, the Open Graph tags (`og:site_name`, `og:type`, `og:title`, `og:description`, `og:url`, `og:image`) and the Twitter card tags (`twitter:card`, `twitter:title`, `twitter:description`, `twitter:image`). It writes no `<title>`, robots, canonical or analytics tag. Markup is stripped and entities are encoded in every value, and a description or title stored as rich text is dropped rather than failing the page.

The `head` section of [`config/aether-seo.php`](config/aether-seo.php) chooses the source fields:

| Key | Default | What it does |
| --- | --- | --- |
| `description` | `excerpt`, `bio_short`, `spotlight_auto_excerpt` | The first field with a value feeds the three description tags. |
| `image` | `featured_image_16_9`, `featured_image`, `spotlight_featured_image` | The first asset feeds `og:image` and `twitter:image`, served through Glide at 1200x630 cropped to its focal point. |
| `keywords` | `clinical_expertise` reads `alternate_name` rows by `text` | A meta keywords tag, only for the collections listed. |

The `aether_seo:description`, `aether_seo:image` and `aether_seo:keywords` tags return the chosen values, for a layout that builds its own tags.

## Document title

A layout includes the `<title>` element in its `<head>`:

```antlers
{{ partial:aether-seo::title }}
```

An entry gets its `document_title` computed, then its stored `title`, then the site name, with tags stripped and entities encoded. A taxonomy term page, and each collection `titles.archive_collections` lists, gets a descriptive heading such as "Posts in Category Events" followed by `titles.separator` and the site name. The heading comes from the partial `titles.heading_partial` names (`aether-seo::term_heading` by default, which a page `<h1>` can include too), and its phrase from `titles.term_headings`. `{{ aether_title }}` returns the escaped title text, for a layout that builds its own element.

### Registering a title formula

A package gives a collection's entries their own title by registering a formula on `UAMSWeb\Aether\Seo\Titles\DocumentTitles`, from its service provider. The add-on exposes it as the collection's `document_title` computed field. To keep composed titles unique within a collection and site, pass the result through `TitleOrdinals::unique()`, which adds ` (2)`, ` (3)` in entry id order to the entries that collide:

```php
use Statamic\Entries\Entry;
use UAMSWeb\Aether\Seo\Titles\DocumentTitles;
use UAMSWeb\Aether\Seo\Titles\TitleOrdinals;

$compose = static fn (Entry $entry): string => implode(' | ', array_filter([
    $entry->get('title'),
    $entry->get('specialty'),
    'UAMS Health',
]));

app(DocumentTitles::class)->register('people', static fn (Entry $entry): string => app(TitleOrdinals::class)
    ->unique($entry, $compose($entry), $compose));
```

Two `people` entries named "John Smith, MD" with the same specialty then render "John Smith, MD | Surgery | UAMS Health" and "John Smith, MD | Surgery | UAMS Health (2)". Only entries whose stored `title` matches are compared, so the stored title must be part of what the formula composes.

## Canonical URL

A layout includes the canonical link in its `<head>`:

```antlers
{{ partial:aether-seo::canonical }}
```

The first source that gives a URL wins:

1. The stored override: the field `canonical.override_field` names (`robots_canonical_meta` by default), when it holds an absolute `http` or `https` URL. Anything else in it is ignored.
2. Each resolver another add-on or the host registered, in registration order.
3. The origin entry's URL, when the page is a localization and the field `canonical.origin_toggle` names (`canonical_from_origin` by default) is on.
4. The page's own `permalink`.
5. The `current_url`, for a page that is not an entry.

The URL is entity-escaped. `{{ aether_canonical }}` returns it unescaped, for a layout that builds its own tag.

To add a source, implement `UAMSWeb\Aether\Seo\Canonical\CanonicalResolver` and register it when your add-on boots. It runs after the stored override and before the origin entry:

```php
use UAMSWeb\Aether\Seo\Canonical\CanonicalUrl;

app(CanonicalUrl::class)->register(new SyndicatedSourceResolver);
```

`resolve()` receives the page's Antlers context and returns a URL, or `null` to let the next source decide.

## Meta robots

A layout includes the robots tag in its `<head>`, in place of any robots tag it writes itself:

```antlers
{{ partial:aether-seo::robots }}
```

The partial writes one `<meta name="robots">` tag:

- While the site-wide setting is on, every page gets `noindex, nofollow`, whatever the entry stores. The setting is the toggle `robots.meta_discourage_field` names (`discourage_indexing`) on the global set `robots.meta_global` names (`uams_multisite_settings`), read for the current site. Set either key to `null` to skip the check.
- Otherwise the entry's toggles are combined, comma-separated, in this order: `noindex` (`robots_index_meta`), `nofollow` (`robots_follow_meta`), `noimageindex` (`robots_imageindex_meta`), `noarchive` (`robots_archive_meta`), `nosnippet` (`robots_snippet_meta`).
- With no directive to write, the partial writes no tag.

While the site-wide setting is on, the site's PDFs and images can carry `X-Robots-Tag: noindex, nofollow` too; that takes a web server rule, described in the wiki's [Discouraging search engines from a whole site](https://github.com/UAMS-Web/aether-seo/wiki/Discouraging-search-engines-from-a-whole-site).

`robots_odp_meta` (noodp) is kept with the entry but never written, because no search engine reads the directive any more. A localization without its own values inherits its origin's toggles. `{{ aether_robots }}` returns the directives alone, for a layout that builds its own tag.

## robots.txt

The add-on serves `/robots.txt` for the whole domain as `text/plain; charset=utf-8`: the crawler rules stored on a global set, trimmed, then a blank line and one `Sitemap:` line for `/sitemaps.xml` on the default site's absolute URL. With no rules stored, the body is the `Sitemap:` line alone.

| Key | Default | Effect |
| --- | --- | --- |
| `robots.txt_route` | `true` | Whether the add-on registers the route at all. |
| `robots.txt_global` | `seo` | The global set that stores the rules. |
| `robots.txt_field` | `robots` | The field on that global set holding the rules as plain text. Its default-site value is served to every site. |
| `robots.txt_sitemap` | `true` | Whether to append the `Sitemap:` line. |

A host that defines its own `/robots.txt` route keeps it: the add-on registers its route among Statamic's web routes, which load after the host's route files, and skips it when a `GET` route for the path already exists. To move a host onto the add-on's route, delete the host's route and controller; the add-on reads the same `seo` global and `robots` field by default. The Control Panel blueprint for that global stays with the host.

## Sitemaps

[Sitemapamic](https://github.com/mitydigital/statamic-sitemapamic) serves each site's `sitemap.xml`. The add-on serves the index across sites at `/sitemaps.xml`, an `application/xml` `<sitemapindex>` with one XML-escaped `<loc>` per configured site, which the `Sitemap:` line in `robots.txt` points at. Like `/robots.txt`, a host that defines its own `/sitemaps.xml` route keeps it, and `sitemap.index_route` set to `false` registers none.

The add-on also fills Sitemapamic's settings once the application has booted:

- `collections`: the list in `sitemap.collections`, with no wildcard. The default is the UAMS site's list: `pages`, `posts`, `people`, `clinical_expertise`, `knowledge_bases`, `post_categories` and `post_tags`. A handle with no collection is skipped. A host replaces the list by publishing `config/aether-seo.php` and setting `sitemap.collections`.
- `taxonomies`: none, so no term archive is listed.
- `defaults`: no `changefreq` or `priority`.
- `mappings.include`: `meta_include_in_xml_sitemap`, the computed Sitemapamic reads to leave an entry out.

A host that publishes its own `config/sitemapamic.php` keeps every key the file sets. The one exception is the `include` mapping, which is added to a `mappings` key that does not name its own.

| Key | Default | Effect |
| --- | --- | --- |
| `sitemap.index_route` | `true` | Whether the add-on registers `/sitemaps.xml`. |
| `sitemap.collections` | the UAMS list above | The collections Sitemapamic lists. |
| `sitemap.inclusion` | `status` for `pages`, `posts`, `clinical_expertise`; `route` for `post_categories`, `post_tags` | The gate each collection's `meta_include_in_xml_sitemap` computed applies. |

### Which entries a sitemap lists

Sitemapamic leaves out unpublished and redirecting entries, but it never reads the `editors_only` and `password_protected` fields. The add-on registers the `meta_include_in_xml_sitemap` computed for each collection in `sitemap.inclusion`, with one of two gates:

- `status`: an Editors Only or password-protected entry is left out whatever its `include_in_xml_sitemap` toggle says. Otherwise an entry whose toggle is off is left out, and one whose toggle is on or unset is listed. The values are read with `value()`, so a localization is gated by its origin's values.
- `route`: for a collection with no status fields, only an entry the Stache `uri` index resolves is listed, which is what the router serves.

The editor toggle is stored under `include_in_xml_sitemap`, never under the mapped handle: Sitemapamic reads a stored value before the computed, so a stored `meta_include_in_xml_sitemap` would bypass the gate.

A package gives a collection its own rule by registering it on `UAMSWeb\Aether\Seo\Sitemaps\SitemapInclusionRules`, from its service provider. The rule replaces the configured gate for that collection, and can call `SitemapInclusion::shouldInclude()` to keep the status checks:

```php
use Statamic\Entries\Entry;
use UAMSWeb\Aether\Seo\Sitemaps\SitemapInclusion;
use UAMSWeb\Aether\Seo\Sitemaps\SitemapInclusionRules;

app(SitemapInclusionRules::class)->register('people', static fn (Entry $entry, mixed $stored): bool => $entry->get('profile_page_query') !== false
    && SitemapInclusion::shouldInclude($entry->value('editors_only'), $entry->value('password_protected'), $entry->value(SitemapInclusion::EDITOR_TOGGLE_HANDLE)));
```

## Metadata audit

`php artisan seo:audit` reports which pages ship a missing, placeholder, duplicated or badly sized description or title, and which are set to noindex. It reads the published entries with a URL from the content store and resolves each description and title through the same tags the head partials use, so it reports what a visitor's page carries. It saves nothing and makes no request, so it never crawls a running server.

```bash
php artisan seo:audit
php artisan seo:audit --collection=pages --collection=news --site=default
php artisan seo:audit --format=json > audit.json
```

The summary comes first: the number of entries scanned, the collections read, and a count for every finding type. Then come the findings, one row per entry and type:

- `missing_description`, `placeholder_description`, `duplicate_description`, `description_too_short`, `description_too_long`;
- `missing_title` (the page falls back to the site name), `placeholder_title`, `duplicate_title`, `title_too_short`, `title_too_long`;
- `noindex`.

Duplicates are compared within a site, ignoring case, markup and spacing, and every entry in a duplicate group is reported once. `--format=json` prints one object with the summary keys before `findings`; `--format=csv` prints the summary on standard error and the rows, with a header, on standard output.

The command exits `0` with no findings, `1` with findings, and `2` when it could not run (an unknown `--collection`, `--site` or `--format`, no collection to read, or an entries driver whose query builder it cannot call, which it names), so a pipeline can tell a clean result from a failed one.

| Key | Default | Effect |
| --- | --- | --- |
| `audit.collections` | `[]` | The collections to read; empty reads every collection with a route. `--collection` replaces it. |
| `audit.placeholders` | `UAMS`, `Just another UAMSHealth site` | Descriptions and titles reported as placeholders, compared ignoring case, markup and spacing. |
| `audit.description_length` | `min` 50, `max` 160 | Description length bounds in characters; `null` skips either. |
| `audit.title_length` | `min` 10, `max` 70 | Title length bounds in characters; `null` skips either. |
| `audit.noindex_field` | `robots_index_meta` | The toggle that marks a page noindex; `null` skips the check. |

## Requirements

- PHP 8.4 or later
- Statamic 6.43.2 or later

Composer also installs [aether-shared](https://github.com/UAMS-Web/aether-shared), whose shared fieldsets the robots fields are to reuse, and [Sitemapamic](https://github.com/mitydigital/statamic-sitemapamic) 4, which serves the sitemaps.

## Installation

```bash
composer require uams-web/aether-seo
```

Statamic discovers the service provider through `extra.laravel.providers` in `composer.json`, so there is nothing to register by hand. To change the add-on's settings, publish its configuration to the host's `config/` directory:

```bash
php artisan vendor:publish --tag=aether-seo-config
```

## License

MIT. See [`LICENSE`](LICENSE).

## Development

- [Development guide](docs/DEVELOPMENT.md): the host application the add-on is exercised in, and the commands to run.
- [Submission checklist](docs/SUBMISSION.md): the Packagist and Marketplace steps.
- `composer ci` runs the gate: repository guards, Pint, Rector, Larastan and Pest.
