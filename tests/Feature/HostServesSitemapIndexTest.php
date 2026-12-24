<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Seo\Tests\Feature;

use Illuminate\Support\Facades\Route;
use Statamic\Facades\Site;
use Statamic\Sites\Site as StatamicSite;
use Tests\TestCase;

/**
 * Host-bound: a real Statamic host with Sitemapamic installed and no
 * `/sitemaps.xml` route of its own gets the add-on's index and its Sitemapamic
 * settings, and Sitemapamic still serves each site's `sitemap.xml`.
 *
 * This class extends the HOST application's `Tests\TestCase`, so it runs only
 * from the root of the host described in `docs/DEVELOPMENT.md`.
 *
 * @command  php artisan test vendor/uams-web/aether-seo/tests/Feature/HostServesSitemapIndexTest.php
 */
final class HostServesSitemapIndexTest extends TestCase
{
    /**
     * The index lists the default site's sitemap, and that sitemap answers.
     */
    public function test_the_host_serves_the_index_and_each_site_sitemap(): void
    {
        // Request the index and parse it
        $response = $this->get('/sitemaps.xml');
        $response->assertOk()->assertHeader('Content-Type', 'application/xml');
        $xml = simplexml_load_string((string) $response->getContent());
        $this->assertInstanceOf(\SimpleXMLElement::class, $xml);
        $this->assertNotNull(Route::getRoutes()->getByName('aether-seo.sitemap-index'));

        // Expect one location per site, the default site's among them
        $locations = [];
        foreach ($xml->sitemap as $sitemap) {
            $locations[] = (string) $sitemap->loc;
        }

        $default = Site::default();
        $this->assertInstanceOf(StatamicSite::class, $default);
        $this->assertCount(Site::all()->count(), $locations);
        $this->assertContains(rtrim((string) $default->absoluteUrl(), '/').'/sitemap.xml', $locations);

        // Expect Sitemapamic to serve the default site's sitemap
        $this->get('/sitemap.xml')->assertOk();
    }

    /**
     * Sitemapamic reads the add-on's settings where the host sets none.
     */
    public function test_sitemapamic_gets_the_include_mapping_and_no_taxonomy_archives(): void
    {
        // Expect the include mapping and an explicit collection list
        $this->assertSame('meta_include_in_xml_sitemap', config('sitemapamic.mappings.include'));
        $this->assertIsArray(config('sitemapamic.collections'));
        $this->assertNotContains('*', config('sitemapamic.collections'));
    }
}
