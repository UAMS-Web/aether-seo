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
    | The tags written into `<head>`: the meta description, and the Open Graph
    | and Twitter card tags.
    |
    */

    'head' => [],

    /*
    |--------------------------------------------------------------------------
    | Canonical URLs
    |--------------------------------------------------------------------------
    |
    | How an entry's canonical URL is chosen, and when an entry may override it.
    |
    */

    'canonical' => [],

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
