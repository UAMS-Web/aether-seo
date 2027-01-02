What a layout and a blueprint can use from the add-on, the route it serves and its console command. Every partial is included with `{{ partial:aether-seo::<name> }}`.

## Partials

| Partial | Writes | Notes |
| --- | --- | --- |
| `aether-seo::title` | `<title>` | The entry's `document_title`, then its stored `title`, then the site name, tags stripped and entities encoded. A term page and the [`titles.archive_collections`](Configuration.md#titles) get a heading and the site name. |
| `aether-seo::seo_meta` | `description`, the `og:` tags, the `twitter:` tags, and `keywords` where configured | Sources come from [`head`](Configuration.md#head). `og:title` and `twitter:title` are the entry's `document_title` when it has one, then its stored `title`, then the site name, as the `<title>` is. Writes no title, robots, canonical or analytics tag. |
| `aether-seo::canonical` | `<link rel="canonical">` | The stored override, registered sources, the origin entry, the entry's URL, then the current URL. The URL is entity-escaped. |
| `aether-seo::robots` | `<meta name="robots">` | `noindex, nofollow` on every page while the [site-wide setting](Configuration.md#robots) is on; otherwise the entry's `robots_*_meta` toggles in the order noindex, nofollow, noimageindex, noarchive, nosnippet. No tag when nothing applies; `robots_odp_meta` is never written. Since v0.4.0. |
| `aether-seo::term_heading` | A term archive's heading, such as "Posts in Category Events" | Can be included in a page `<h1>` too, so the wording lives in one place. |

## Tags

| Tag | Returns |
| --- | --- |
| `{{ aether_title }}` | The escaped `<title>` text, for a layout that writes its own element. |
| `{{ aether_title:term_heading }}` | The escaped term heading. Takes a `taxonomy` parameter in place of the page's. |
| `{{ aether_canonical }}` | The canonical URL, unescaped. Escape it with the `entities` modifier when writing it yourself. |
| `{{ aether_robots }}` | The robots directives, comma-separated, or nothing. Since v0.4.0. |
| `{{ aether_seo:description }}` | The first value from the `head.description` chain, as stored. |
| `{{ aether_seo:image }}` | The asset id of the first image from the `head.image` chain. Pass it to `{{ glide :src }}`. |
| `{{ aether_seo:keywords }}` | The keyword list for the current collection, or nothing for a collection not configured. |

## Routes

| Path | Name | Serves |
| --- | --- | --- |
| `/sitemaps.xml` | `aether-seo.sitemap-index` | A `<sitemapindex>` with each site's `sitemap.xml`, as `application/xml`. Registered only when the host has no `/sitemaps.xml` route of its own. Since v0.2.0. |
| `/robots.txt` | `aether-seo.robots` | The rules on the [`robots`](Configuration.md#robots) global field, then the `Sitemap:` line, as plain text. Registered only when the host has no `/robots.txt` route of its own. Since v0.2.0. |

## Console command

`php artisan seo:audit [--collection=<handle>]... [--site=<handle>]... [--format=table|json|csv]`. Since v0.2.0.

It reads the published entries with a URL and reports each missing, placeholder, duplicated (within a site) or badly sized description or title, and each noindex page, resolving the description and title through `aether_seo:description` and `aether_title`. It prints the number of entries scanned and a count per finding type before any finding. It saves nothing and makes no request. It exits `0` with no findings, `1` with findings, and `2` when an option names nothing, there is no collection to read, or the entries driver hands back a query builder built on neither Statamic's Stache nor its Eloquent base, which it names. It queries entries through the query builder of the Stache driver or of `statamic/eloquent-driver`. Its settings are under [`audit`](Configuration.md#audit).

| Format | Summary | Findings |
| --- | --- | --- |
| `table` | First lines of standard output | A table after it |
| `json` | `scanned`, `collections`, `sites` and `counts` keys | The `findings` key |
| `csv` | Standard error | Standard output, with a header row |

`php artisan seo:noindex-markers`. Since v0.5.0.

It rebuilds the [marker files](Discouraging-search-engines-from-a-whole-site.md#marker-files) from the stored settings and names the sites they cover. It exits `0`, or `1` when a marker could not be written or removed.

## Fieldsets

| Fieldset | Field | What it produces | Editor page |
| --- | --- | --- | --- |
| `aether-seo::uamsweb_entry_seo_meta` | `canonical_from_origin` | `<link rel="canonical">` pointing at the origin entry, on a localization | [Choosing the canonical URL for an entry](Choosing-the-canonical-URL-for-an-entry.md) |
| `aether-seo::uamsweb_entry_seo_robots` | `robots_index_meta` | `noindex` in `<meta name="robots">` | [Setting robots directives on an entry](Setting-robots-directives-on-an-entry.md) |
| | `robots_follow_meta` | `nofollow` in `<meta name="robots">` | the same |
| | `robots_imageindex_meta` | `noimageindex` in `<meta name="robots">` | the same |
| | `robots_archive_meta` | `noarchive` in `<meta name="robots">` | the same |
| | `robots_snippet_meta` | `nosnippet` in `<meta name="robots">` | the same |
| | `robots_odp_meta` | nothing: stored, never written | the same |
| | `robots_canonical_meta` | `<link rel="canonical">` with that address, when it is absolute `http` or `https` | [Choosing the canonical URL for an entry](Choosing-the-canonical-URL-for-an-entry.md) |
| `aether-seo::uamsweb_entry_sitemap` | `include_in_xml_sitemap` | the entry's `<url>` in its site's `sitemap.xml`, or none when off | [Choosing whether an entry is in the sitemap](Choosing-whether-an-entry-is-in-the-sitemap.md) |

The handles match the UAMS site's own copies, so values already stored on entries keep working.

## Example

```antlers
<h1>{{ partial:aether-seo::term_heading }}</h1>
<link rel="canonical" href="{{ aether_canonical | entities }}">
```
