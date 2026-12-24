<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Aether SEO configuration
|--------------------------------------------------------------------------
|
| Statamic merges this file into the application's config under the add-on's
| handle, so `config('aether-seo.titles')` reads the first section. The host
| publishes it to its own `config/` directory with:
|
|     php artisan vendor:publish --tag=aether-seo-config
|
| Each section below belongs to one part of the SEO layer and is empty until
| the ticket that builds that part fills it in. Every setting a ticket adds
| carries a comment saying what it does and which values it takes, and a
| default that is safe to leave unset.
|
*/

return [

    /*
    |--------------------------------------------------------------------------
    | Document titles
    |--------------------------------------------------------------------------
    |
    | How the `<title>` element is composed: the title registry, the separator
    | and the site name that follows an entry's own title.
    |
    */

    'titles' => [],

    /*
    |--------------------------------------------------------------------------
    | Head tags
    |--------------------------------------------------------------------------
    |
    | The tags `{{ partial:aether-seo::seo_meta }}` writes into `<head>`: the meta
    | description, the Open Graph and Twitter card tags and the meta keywords. Each
    | chain lists entry field handles in order; the first one with a value feeds the
    | tag, so a site names its own fields here.
    |
    */

    'head' => [

        // The fields the meta, Open Graph and Twitter descriptions come from, in
        // order. With no value, or when the first value is stored as rich text,
        // the description tags are left out.
        'description' => ['excerpt', 'bio_short', 'spotlight_auto_excerpt'],

        // The single-asset fields the social image comes from, in order. The image
        // is served through Glide at 1200x630, cropped to the asset's focal point;
        // with no image the Twitter card is `summary` instead of
        // `summary_large_image`.
        'image' => ['featured_image_16_9', 'featured_image', 'spotlight_featured_image'],

        // The collections that get a meta keywords tag, keyed by collection handle:
        // `field` is the entry field holding one row per keyword and `key` the row
        // key holding its text. Other collections get no keywords tag.
        'keywords' => [
            'clinical_expertise' => ['field' => 'alternate_name', 'key' => 'text'],
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Canonical URLs
    |--------------------------------------------------------------------------
    |
    | How an entry's canonical URL is chosen, and when an entry may override it.
    | `{{ partial:aether-seo::canonical }}` takes the first of: the override
    | field when it holds an absolute http(s) URL, any resolver another add-on
    | registered, the origin entry when the origin toggle is on, the entry's
    | own URL, then the current URL.
    |
    */

    'canonical' => [

        // The entry field holding a hand-set canonical URL. A value that is not
        // an absolute http or https URL is ignored.
        'override_field' => 'robots_canonical_meta',

        // The toggle that points a localization's canonical at its origin entry.
        'origin_toggle' => 'canonical_from_origin',

    ],

    /*
    |--------------------------------------------------------------------------
    | Robots
    |--------------------------------------------------------------------------
    |
    | The per-entry meta robots directives and the site's `robots.txt`.
    |
    */

    'robots' => [],

    /*
    |--------------------------------------------------------------------------
    | Sitemaps
    |--------------------------------------------------------------------------
    |
    | The cross-site sitemap index and what each site's sitemap includes.
    |
    */

    'sitemap' => [],

    /*
    |--------------------------------------------------------------------------
    | Metadata audit
    |--------------------------------------------------------------------------
    |
    | What the metadata audit command checks and reports.
    |
    */

    'audit' => [],

];
