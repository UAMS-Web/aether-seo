<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Seo\Tests\Feature;

use PHPUnit\Framework\Attributes\DataProvider;
use Statamic\Facades\Fieldset;
use Tests\TestCase;

/**
 * Host-bound: a real Statamic host that installs the add-on resolves the SEO
 * entry fieldsets through the `aether-seo::` namespace, with the
 * `aether-shared::` fields they import.
 *
 * This class extends the HOST application's `Tests\TestCase`, so it runs only
 * from the root of the host described in `docs/DEVELOPMENT.md`.
 *
 * @command  php artisan test vendor/uams-web/aether-seo/tests/Feature/HostServesEntryFieldsetsTest.php
 */
final class HostServesEntryFieldsetsTest extends TestCase
{
    /**
     * Each fieldset and the handles it serves.
     *
     * @return array<string, array{string, list<string>}> The fieldset handle and its field handles, by fieldset.
     */
    public static function fieldsets(): array
    {
        return [
            'seo meta' => ['uamsweb_entry_seo_meta', ['canonical_from_origin']],
            'seo robots' => ['uamsweb_entry_seo_robots', [
                'robots_index_meta',
                'robots_follow_meta',
                'robots_odp_meta',
                'robots_imageindex_meta',
                'robots_archive_meta',
                'robots_snippet_meta',
                'robots_canonical_meta',
            ]],
            'sitemap' => ['uamsweb_entry_sitemap', ['include_in_xml_sitemap']],
        ];
    }

    /**
     * The fieldset resolves through the add-on's namespace with every handle.
     *
     * @param  string  $handle  The fieldset handle, without the namespace.
     * @param  list<string>  $fields  The field handles it must serve.
     */
    #[DataProvider('fieldsets')]
    public function test_the_host_resolves_the_fieldset_through_the_namespace(string $handle, array $fields): void
    {
        // Find the fieldset through the add-on's namespace
        $fieldset = Fieldset::find('aether-seo::'.$handle);
        $this->assertNotNull($fieldset);

        // Expect its resolved fields, imports included, to be exactly the handles listed
        $this->assertSame($fields, array_keys($fieldset->fields()->all()->all()));
    }
}
