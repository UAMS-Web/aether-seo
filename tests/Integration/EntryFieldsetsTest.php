<?php

declare(strict_types=1);

use Statamic\Facades\Fieldset;
use Statamic\Fields\Field;
use UAMSWeb\Aether\Seo\Sitemaps\SitemapamicDefaults;
use UAMSWeb\Aether\Seo\Sitemaps\SitemapInclusion;

/**
 * The SEO entry fieldsets the add-on serves keep the handles stored entries and
 * the WordPress importer's field mapping read.
 *
 * Renaming or dropping a handle here strands every value already saved under it,
 * so the list below is the contract: change it only together with a migration of
 * the stored data and the importer's mapping.
 *
 * @command  vendor/bin/pest tests/Integration/EntryFieldsetsTest.php
 */

/**
 * The fields of one of the add-on's fieldsets, keyed by handle, with each
 * imported field resolved.
 *
 * @param  string  $handle  The fieldset handle, without the namespace.
 * @return array<string, Field> The fieldset's fields by handle.
 */
function seoFieldsetFields(string $handle): array
{
    // Find the fieldset through the add-on's namespace
    $fieldset = Fieldset::find('aether-seo::'.$handle);
    expect($fieldset)->not->toBeNull();

    // Resolve its fields, imports included
    /** @var array<string, Field> */
    return $fieldset?->fields()->all()->all() ?? [];
}

it('serves each field under its original handle and type', function (string $fieldset, string $handle, string $type): void {
    // Read the fieldset's resolved fields
    $fields = seoFieldsetFields($fieldset);

    // Expect the handle present with its original field type
    expect($fields)->toHaveKey($handle)
        ->and($fields[$handle]->type())->toBe($type);
})->with([
    ['uamsweb_entry_seo_meta', 'canonical_from_origin', 'toggle'],
    ['uamsweb_entry_seo_robots', 'robots_index_meta', 'true_false'],
    ['uamsweb_entry_seo_robots', 'robots_follow_meta', 'true_false'],
    ['uamsweb_entry_seo_robots', 'robots_odp_meta', 'true_false'],
    ['uamsweb_entry_seo_robots', 'robots_imageindex_meta', 'true_false'],
    ['uamsweb_entry_seo_robots', 'robots_archive_meta', 'true_false'],
    ['uamsweb_entry_seo_robots', 'robots_snippet_meta', 'true_false'],
    ['uamsweb_entry_seo_robots', 'robots_canonical_meta', 'url'],
    ['uamsweb_entry_sitemap', 'include_in_xml_sitemap', 'toggle'],
]);

it('serves exactly the handles the contract lists, and no others', function (): void {
    // Collect every handle across the three fieldsets
    $handles = array_merge(
        array_keys(seoFieldsetFields('uamsweb_entry_seo_meta')),
        array_keys(seoFieldsetFields('uamsweb_entry_seo_robots')),
        array_keys(seoFieldsetFields('uamsweb_entry_sitemap')),
    );

    // Expect the nine contract handles, in fieldset order
    expect($handles)->toBe([
        'canonical_from_origin',
        'robots_index_meta',
        'robots_follow_meta',
        'robots_odp_meta',
        'robots_imageindex_meta',
        'robots_archive_meta',
        'robots_snippet_meta',
        'robots_canonical_meta',
        'include_in_xml_sitemap',
    ]);
});

it('keeps the sitemap opt-out on and the origin canonical off by default', function (): void {
    // Read the two toggles' defaults
    $sitemap = seoFieldsetFields('uamsweb_entry_sitemap')['include_in_xml_sitemap'] ?? null;
    $canonical = seoFieldsetFields('uamsweb_entry_seo_meta')['canonical_from_origin'] ?? null;

    // Expect the sitemap toggle on and the origin canonical off
    expect($sitemap?->defaultValue())->toBeTrue()
        ->and($canonical?->defaultValue())->toBeFalse();
});

it('resolves the robots fields from the shared uamsweb_common fields', function (): void {
    // Read the noindex toggle and the canonical URL field
    $fields = seoFieldsetFields('uamsweb_entry_seo_robots');

    // Expect the shared field's config underneath this fieldset's overrides
    expect($fields['robots_index_meta']->config())->toHaveKey('label_true', 'Yes')
        ->and($fields['robots_index_meta']->display())->toBe('Do not display this page in search engine results (noindex)')
        ->and($fields['robots_canonical_meta']->config())->toHaveKey('placeholder', 'e.g., https://uams.edu/')
        ->and($fields['robots_canonical_meta']->display())->toBe('Canonical URL');
});

it('stores no field under the handle the sitemap inclusion computed uses, in any fieldset', function (): void {
    // Every fieldset the add-on ships, by file, so a new one is covered too
    $files = glob(dirname(__DIR__, 2).'/resources/fieldsets/*.yaml') ?: [];
    $handles = [];
    foreach ($files as $file) {
        $handles = [...$handles, ...array_keys(seoFieldsetFields(basename($file, '.yaml')))];
    }

    // A stored value under the mapped handle would shadow the computed gate
    expect($files)->toHaveCount(3)
        ->and($handles)->toContain(SitemapInclusion::EDITOR_TOGGLE_HANDLE)
        ->and($handles)->not->toContain(SitemapamicDefaults::INCLUDE_HANDLE);
});
