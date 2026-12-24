<?php

declare(strict_types=1);

use UAMSWeb\Aether\Seo\Sitemaps\SitemapamicDefaults;

/**
 * The Sitemapamic settings the add-on fills, and the host settings it keeps.
 */

/**
 * Sitemapamic's own defaults, as its config file ships them.
 *
 * @return array<string, mixed> The defaults.
 */
function sitemapamicVendorDefaults(): array
{
    return [
        'collections' => ['*'],
        'taxonomies' => ['*'],
        'defaults' => ['changefreq' => null, 'priority' => null],
        'mode' => 'automatic',
        'mappings' => ['include' => 'meta_include_in_xml_sitemap', 'changefreq' => 'meta_change_frequency', 'priority' => 'meta_priority'],
    ];
}

it('sets the collections, no taxonomies, no defaults and the include mapping when the host publishes nothing', function (): void {
    // Apply the add-on's settings over Sitemapamic's defaults
    $config = SitemapamicDefaults::apply(sitemapamicVendorDefaults(), [], ['pages', 'posts']);

    // Expect the add-on's list, no taxonomy archives, and Sitemapamic's other keys kept
    expect($config['collections'])->toBe(['pages', 'posts'])
        ->and($config['taxonomies'])->toBe([])
        ->and($config['defaults'])->toBe(['changefreq' => null, 'priority' => null])
        ->and($config['mode'])->toBe('automatic')
        ->and($config['mappings'])->toBe(['include' => 'meta_include_in_xml_sitemap', 'changefreq' => 'meta_change_frequency', 'priority' => 'meta_priority']);
});

it('keeps every key the host publishes', function (): void {
    // A host file that sets each of the add-on's keys
    $host = [
        'collections' => ['events'],
        'taxonomies' => ['topics'],
        'defaults' => ['changefreq' => 'weekly', 'priority' => '0.5'],
        'mappings' => ['include' => 'show_in_sitemap'],
    ];

    // Apply over the merged config, which carries the host's values
    $config = SitemapamicDefaults::apply([...sitemapamicVendorDefaults(), ...$host], $host, ['pages']);

    // Expect the host's values
    expect($config['collections'])->toBe(['events'])
        ->and($config['taxonomies'])->toBe(['topics'])
        ->and($config['defaults'])->toBe(['changefreq' => 'weekly', 'priority' => '0.5'])
        ->and($config['mappings'])->toBe(['include' => 'show_in_sitemap']);
});

it('adds the include mapping to a host mappings key that does not name one', function (): void {
    // A host file whose mappings key replaces Sitemapamic's and leaves include out
    $host = ['collections' => ['pages'], 'mappings' => ['changefreq' => 'freq']];

    // Apply over the merged config
    $config = SitemapamicDefaults::apply([...sitemapamicVendorDefaults(), ...$host], $host, ['news']);

    // Expect the include mapping added beside the host's, and the host's collections kept
    expect($config['mappings'])->toBe(['changefreq' => 'freq', 'include' => 'meta_include_in_xml_sitemap'])
        ->and($config['collections'])->toBe(['pages'])
        ->and($config['taxonomies'])->toBe([]);
});

it('adds the include mapping when the config has no mappings at all', function (mixed $mappings): void {
    // A merged config whose mappings key is missing or not an array
    $current = ['collections' => ['*']];
    if ($mappings !== 'absent') {
        $current['mappings'] = $mappings;
    }

    // Apply with no host file
    $config = SitemapamicDefaults::apply($current, [], []);

    // Expect only the include mapping
    expect($config['mappings'])->toBe(['include' => 'meta_include_in_xml_sitemap'])
        ->and($config['collections'])->toBe([]);
})->with(['absent' => ['absent'], 'null' => [null], 'a string' => ['include']]);
