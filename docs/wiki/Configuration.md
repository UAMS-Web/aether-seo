`config/aether-seo.php` names the fields the head tags read, the wording of term-archive titles, where `robots.txt` comes from, what the sitemaps list and what the metadata audit reports. Publish it with `php artisan vendor:publish --tag=aether-seo-config` to change a key. A key the published file leaves out keeps the add-on's default, so a file published by an earlier release still works.

## `head`

Read by `{{ partial:aether-seo::seo_meta }}`.

| Key | Type | Default | Effect |
| --- | --- | --- | --- |
| `description` | list of field handles | `excerpt`, `bio_short`, `spotlight_auto_excerpt` | The first field with a value feeds `description`, `og:description` and `twitter:description`. A value stored as rich text leaves the three tags out. |
| `image` | list of field handles | `featured_image_16_9`, `featured_image`, `spotlight_featured_image` | The first single-asset field with a value feeds `og:image` and `twitter:image`, served through Glide at 1200x630 cropped to the asset's focal point. With no image the Twitter card is `summary`. |
| `keywords` | map of collection handle to `field` and `key` | `clinical_expertise` reads `alternate_name` rows by `text` | Writes `<meta name="keywords">` for the listed collections only, one keyword per row, commas removed from each. |

## `canonical`

Read by `{{ partial:aether-seo::canonical }}`.

| Key | Type | Default | Effect |
| --- | --- | --- | --- |
| `override_field` | field handle | `robots_canonical_meta` | A value that is an absolute `http` or `https` URL becomes the canonical, ahead of every other source. Anything else is ignored. |
| `origin_toggle` | field handle | `canonical_from_origin` | When on, a translated entry's canonical points at its origin entry. |

## `robots`

Read by the `/robots.txt` route (since v0.2.0) and the `aether-seo::robots` partial (since v0.4.0).

| Key | Type | Default | Effect |
| --- | --- | --- | --- |
| `meta_global` | global set handle or `null` | `uams_multisite_settings` | The global set holding the site-wide "discourage search engines" toggle, read for the current site. `null` skips the check. Since v0.4.0. |
| `meta_discourage_field` | field handle or `null` | `discourage_indexing` | The toggle on that global set. While it is on, every page writes `noindex, nofollow`, whatever the entry stores. `null` skips the check. Since v0.4.0. |
| `txt_route` | bool | `true` | Whether the add-on registers `/robots.txt`. A host route for the path takes precedence either way. |
| `txt_global` | global set handle | `seo` | The global set holding the crawler rules. |
| `txt_field` | field handle | `robots` | The plain-text field with the rules. Its default-site value is served for the whole domain. |
| `txt_sitemap` | bool | `true` | Appends a blank line and `Sitemap: <default site URL>/sitemaps.xml`. |
| `files.site_folders` | list of URL paths | empty | The paths holding one folder per site, named after the site's handle. A file in such a folder follows that site's toggle; any other file is covered only while every site has it on. See [Discouraging search engines](Discouraging-search-engines-from-a-whole-site.md#pdfs-images-and-other-files). Since v0.5.0. |
| `files.marker_path` | directory path or `null` | `null` (`storage/aether-seo/noindex`) | Where the marker files the web server reads are written. Since v0.5.0. |

## `titles`

Read by `{{ partial:aether-seo::title }}` on a taxonomy term page and on the collections that stand in for term archives.

| Key | Type | Default | Effect |
| --- | --- | --- | --- |
| `heading_partial` | partial name | `aether-seo::term_heading` | Renders the heading. A site can name its own, such as `taxonomies/term_heading`; it receives the page context with `taxonomy` set. |
| `term_headings` | map of taxonomy handle to phrase | `post_categories`: "Posts in Category", `post_tags`: "Posts Tagged with" | The phrase before the term title. A taxonomy not listed gets the term title alone. |
| `archive_collections` | map of collection handle to taxonomy handle | `post_categories` and `post_tags`, each to itself | Entries in these collections get the term-archive title, using the mapped taxonomy's phrase. |
| `separator` | string or `null` | ` \| ` | Joins the heading to the site name. `null` leaves the site name off. |

## `sitemap`

Read when the application boots, and by the `/sitemaps.xml` route. Since v0.2.0.

| Key | Type | Default | Effect |
| --- | --- | --- | --- |
| `index_route` | bool | `true` | Whether the add-on registers `/sitemaps.xml`. A host route for the path takes precedence either way. |
| `collections` | list of collection handles | `pages`, `posts`, `people`, `clinical_expertise`, `knowledge_bases`, `post_categories`, `post_tags` (the UAMS site's list) | Becomes Sitemapamic's `collections`, unless the host's own `config/sitemapamic.php` sets that key. No wildcard; a handle with no collection is skipped. |
| `inclusion` | map of collection handle to `status` or `route` | `pages`, `posts`, `clinical_expertise`: `status`; `post_categories`, `post_tags`: `route` | The gate each collection's `meta_include_in_xml_sitemap` computed applies. `status` leaves out an Editors Only or password-protected entry, and otherwise one whose `include_in_xml_sitemap` toggle is off; `route` lists only an entry the Stache `uri` index resolves. An unknown mode, or a value that is not a map of handles to modes, registers no gate and logs a warning naming it. A rule registered on `SitemapInclusionRules` replaces the gate for its collection; see [Registering a sitemap inclusion rule](Registering-a-sitemap-inclusion-rule.md). Since v0.3.0. |

The add-on also sets Sitemapamic's `taxonomies` to none and its `defaults` to no `changefreq` or `priority`, where the host's `config/sitemapamic.php` does not set them. It always sets `mappings.include` to `meta_include_in_xml_sitemap` unless the host's file names its own `include`.

## `audit`

Read by `php artisan seo:audit`. Since v0.2.0.

| Key | Type | Default | Effect |
| --- | --- | --- | --- |
| `collections` | list of collection handles | `[]` | The collections the audit reads. Empty reads every collection with a route. `--collection` replaces it. |
| `placeholders` | list of strings | `UAMS`, `Just another UAMSHealth site` | Descriptions and titles reported as `placeholder_description` or `placeholder_title`, compared ignoring case, markup and spacing. |
| `description_length` | `min` and `max`, each an integer or `null` | 50 and 160 | A description outside these is `description_too_short` or `description_too_long`. `null` skips that bound. |
| `title_length` | `min` and `max`, each an integer or `null` | 10 and 70 | The same for the title the partial renders, a composed title included. |
| `noindex_field` | field handle or `null` | `robots_index_meta` | An entry with this toggle on is reported as `noindex`. `null` skips the check. |

## Example

```php
// config/aether-seo.php
return [
    'head' => [
        'description' => ['summary', 'excerpt'],
    ],
    'titles' => [
        'term_headings' => ['topics' => 'Stories about'],
        'archive_collections' => ['topic_pages' => 'topics'],
    ],
];
```

A `topic_pages` entry titled "Cancer" then renders `<title>Stories about Cancer | UAMS</title>`.
