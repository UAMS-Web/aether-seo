<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Seo\Tests\Feature;

use Statamic\Entries\Entry as StatamicEntry;
use Statamic\Facades\Collection;
use Statamic\Facades\Entry;
use Tests\TestCase;
use UAMSWeb\Aether\Seo\Sitemaps\SitemapamicDefaults;
use UAMSWeb\Aether\Seo\Sitemaps\SitemapInclusion;

/**
 * Host-bound: once a real host has booted, the `pages` collection carries the
 * add-on's status gate as its `meta_include_in_xml_sitemap` computed, the field
 * Sitemapamic's `include` mapping reads.
 *
 * The entries are made and never saved, so the host's content is untouched.
 *
 * @command  php artisan test vendor/uams-web/aether-seo/tests/Feature/HostGatesSitemapInclusionTest.php
 */
final class HostGatesSitemapInclusionTest extends TestCase
{
    /**
     * A public page is listed, and an Editors Only, password-protected or opted-out one is not.
     */
    public function test_the_pages_collection_carries_the_status_gate(): void
    {
        if (Collection::findByHandle('pages') === null) {
            $this->markTestSkipped('The host has no `pages` collection.');
        }

        // Expect the gate to follow each entry's status values
        $this->assertTrue($this->included([]));
        $this->assertTrue($this->included([SitemapInclusion::EDITOR_TOGGLE_HANDLE => true]));
        $this->assertFalse($this->included(['editors_only' => true, SitemapInclusion::EDITOR_TOGGLE_HANDLE => true]));
        $this->assertFalse($this->included(['password_protected' => true]));
        $this->assertFalse($this->included([SitemapInclusion::EDITOR_TOGGLE_HANDLE => false]));
    }

    /**
     * The computed inclusion value of an unsaved `pages` entry with the given data.
     *
     * @param  array<string, mixed>  $data  The entry data.
     * @return mixed The computed value.
     */
    private function included(array $data): mixed
    {
        // Make the entry without saving it
        $entry = Entry::make();
        $this->assertInstanceOf(StatamicEntry::class, $entry);
        $entry->collection('pages');
        $entry->data($data);

        return $entry->getComputed(SitemapamicDefaults::INCLUDE_HANDLE);
    }
}
