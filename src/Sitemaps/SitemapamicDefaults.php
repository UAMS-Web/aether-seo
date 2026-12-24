<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Seo\Sitemaps;

/**
 * Sets the Sitemapamic settings the add-on owns, keeping whatever the host sets.
 *
 * Laravel merges a package's config by top-level key only, so a host that
 * publishes `config/sitemapamic.php` replaces each key it lists whole. This fills
 * the keys the host's file leaves out: the collection list from
 * `aether-seo.sitemap.collections`, no taxonomy archives, no `changefreq` or
 * `priority`, and the `include` mapping, which is added even inside a `mappings`
 * key the host sets unless that key names its own `include`.
 */
final class SitemapamicDefaults
{
    /**
     * The computed handle Sitemapamic reads to decide whether an entry is listed.
     */
    public const string INCLUDE_HANDLE = 'meta_include_in_xml_sitemap';

    /**
     * The Sitemapamic config with the add-on's settings filled in.
     *
     * @param  array<array-key, mixed>  $current  The merged `sitemapamic` config.
     * @param  array<array-key, mixed>  $host  The host's own `config/sitemapamic.php`, or an empty array when it has none.
     * @param  list<string>  $collections  The collections to list.
     * @return array<array-key, mixed> The config to set.
     */
    public static function apply(array $current, array $host, array $collections): array
    {
        // Fill each top-level key the host's file leaves out
        $defaults = [
            'collections' => $collections,
            'taxonomies' => [],
            'defaults' => ['changefreq' => null, 'priority' => null],
        ];
        foreach ($defaults as $key => $value) {
            if (! array_key_exists($key, $host)) {
                $current[$key] = $value;
            }
        }

        // Keep the include mapping unless the host names its own
        $mappings = is_array($current['mappings'] ?? null) ? $current['mappings'] : [];
        $hostMappings = is_array($host['mappings'] ?? null) ? $host['mappings'] : [];
        if (! array_key_exists('include', $hostMappings)) {
            $mappings['include'] = self::INCLUDE_HANDLE;
        }

        $current['mappings'] = $mappings;

        return $current;
    }
}
