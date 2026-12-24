`config/aether-seo.php` names the fields the head tags read and the wording of term-archive titles. Publish it with `php artisan vendor:publish --tag=aether-seo-config` to change a key. A key the published file leaves out keeps the add-on's default, so a file published by an earlier release still works.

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

## `titles`

Read by `{{ partial:aether-seo::title }}` on a taxonomy term page and on the collections that stand in for term archives.

| Key | Type | Default | Effect |
| --- | --- | --- | --- |
| `heading_partial` | partial name | `aether-seo::term_heading` | Renders the heading. A site can name its own, such as `taxonomies/term_heading`; it receives the page context with `taxonomy` set. |
| `term_headings` | map of taxonomy handle to phrase | `post_categories`: "Posts in Category", `post_tags`: "Posts Tagged with" | The phrase before the term title. A taxonomy not listed gets the term title alone. |
| `archive_collections` | map of collection handle to taxonomy handle | `post_categories` and `post_tags`, each to itself | Entries in these collections get the term-archive title, using the mapped taxonomy's phrase. |
| `separator` | string or `null` | ` \| ` | Joins the heading to the site name. `null` leaves the site name off. |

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
