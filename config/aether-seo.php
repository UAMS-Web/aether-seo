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
    | How `{{ partial:aether-seo::title }}` composes the `<title>` element. An
    | entry gets its `document_title` computed (from a formula registered on
    | `UAMSWeb\Aether\Seo\Titles\DocumentTitles`), then its stored title, then
    | the site name. A taxonomy term page, and each collection listed under
    | `archive_collections`, gets a descriptive heading and the site name.
    |
    */

    'titles' => [

        // The partial that renders a term archive's heading, named as the partial
        // tag takes it. A site can name its own, such as `taxonomies/term_heading`;
        // it receives the page context with `taxonomy` set.
        'heading_partial' => 'aether-seo::term_heading',

        // The phrase before the term title in the heading, by taxonomy handle. A
        // taxonomy not listed here gets the term title alone.
        'term_headings' => [
            'post_categories' => 'Posts in Category',
            'post_tags' => 'Posts Tagged with',
        ],

        // Collections whose entries stand in for a taxonomy's term archives, and
        // the taxonomy each one's heading uses.
        'archive_collections' => [
            'post_categories' => 'post_categories',
            'post_tags' => 'post_tags',
        ],

        // What joins a term-archive heading to the site name. Set it to null to
        // leave the site name off.
        'separator' => ' | ',

    ],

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
    | `{{ partial:aether-seo::robots }}` writes one `<meta name="robots">` tag:
    | `noindex, nofollow` on every page while the site-wide toggle below is on,
    | otherwise the entry's `robots_*_meta` toggles in the order noindex,
    | nofollow, noimageindex, noarchive, nosnippet. `robots_odp_meta` is stored
    | but never written.
    |
    | The add-on serves `/robots.txt` for the whole domain: the crawler rules
    | stored on a global set's field, then a blank line and a `Sitemap:` line for
    | `/sitemaps.xml` on the default site. A host that defines its own
    | `/robots.txt` route keeps it; the add-on then registers none.
    |
    */

    'robots' => [

        // The handle of the global set holding the site-wide "discourage search
        // engines" toggle, read for the current site. Null turns the check off.
        'meta_global' => 'uams_multisite_settings',

        // The handle of that toggle on the global set. While it is on, every page
        // emits `noindex, nofollow`, whatever the entry stores.
        'meta_discourage_field' => 'discourage_indexing',

        // Whether the add-on registers the `/robots.txt` route at all. Set it to
        // false to leave the path to the host or to another package.
        'txt_route' => true,

        // The handle of the global set that stores the crawler rules.
        'txt_global' => 'seo',

        // The handle of the field on that global set holding the rules, as plain
        // text. Its default-site value is served to every site.
        'txt_field' => 'robots',

        // Whether to append `Sitemap: <default site URL>/sitemaps.xml`.
        'txt_sitemap' => true,

        // Keeping PDFs, images and other files out of search results while the
        // toggle above is on. The web server sends those files, so it needs a
        // rule that reads the marker files; the wiki page on discouraging
        // search engines holds it. `site_folders` lists the URL paths that hold
        // one folder per site, named after the site's handle, such as
        // `assets/files`; a file anywhere else may be shared, and is covered
        // only while every site has the toggle on. `marker_path` is where the
        // markers are written, outside the web root; null means
        // `storage/aether-seo/noindex`.
        'files' => [
            'site_folders' => [],
            'marker_path' => null,
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Sitemaps
    |--------------------------------------------------------------------------
    |
    | The cross-site sitemap index and what each site's sitemap includes.
    |
    | Sitemapamic serves each site's `sitemap.xml`; the add-on serves the index
    | across sites at `/sitemaps.xml` and fills Sitemapamic's settings: the
    | collections below, no taxonomy archives, no `changefreq` or `priority`,
    | and the `include` mapping to the `meta_include_in_xml_sitemap` computed.
    | A key the host's own `config/sitemapamic.php` sets wins, except that the
    | `include` mapping is added to a `mappings` key that does not name one.
    |
    */

    'sitemap' => [

        // Whether the add-on registers the `/sitemaps.xml` route at all. A host
        // route for the path takes precedence either way.
        'index_route' => true,

        // The collections Sitemapamic lists, by handle. No wildcard, so a new
        // collection is listed only once it is added here, and a plain handle
        // lists that collection's entries, never the terms of a taxonomy attached
        // to it. A handle with no collection is skipped. The default is the UAMS
        // site's list; a host replaces it by publishing this file.
        'collections' => [
            'pages',
            'posts',
            'people',
            'clinical_expertise',
            'knowledge_bases',
            'post_categories',
            'post_tags',
        ],

        // The gate each collection's `meta_include_in_xml_sitemap` computed
        // applies, by collection handle. `status` excludes an Editors Only or
        // password-protected entry whatever its `include_in_xml_sitemap` toggle
        // says, and otherwise an entry whose toggle is off. `route` lists only an
        // entry the Stache `uri` index resolves, for collections with no status
        // fields. A rule a package registers on `SitemapInclusionRules` replaces
        // the gate here; that is how the owner of a collection such as `people`
        // or `knowledge_bases` supplies its own. An unknown mode, or a value that
        // is not a map of handles to modes, registers no gate and logs a warning.
        'inclusion' => [
            'pages' => 'status',
            'posts' => 'status',
            'clinical_expertise' => 'status',
            'post_categories' => 'route',
            'post_tags' => 'route',
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Metadata audit
    |--------------------------------------------------------------------------
    |
    | What `php artisan seo:audit` checks. It reads the published entries with
    | a URL, resolves each one's description and title as the head partials do,
    | and reports a missing, placeholder, duplicated (within a site) or badly
    | sized one, and a page set to noindex.
    |
    */

    'audit' => [

        // The collections to read. Empty reads every collection with a route.
        // `--collection` on the command line replaces this list.
        'collections' => [],

        // Descriptions and titles that count as placeholders rather than real
        // text. Compared ignoring case, markup and extra spaces.
        'placeholders' => ['UAMS', 'Just another UAMSHealth site'],

        // The shortest and longest description, in characters, before it is
        // reported. Set either to null to skip that check.
        'description_length' => ['min' => 50, 'max' => 160],

        // The shortest and longest title, in characters, before it is reported.
        // Set either to null to skip that check.
        'title_length' => ['min' => 10, 'max' => 70],

        // The toggle field that marks a page noindex. Null skips the check.
        'noindex_field' => 'robots_index_meta',

    ],

];
