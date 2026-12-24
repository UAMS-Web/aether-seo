<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Seo\Tests\Feature;

use Statamic\Facades\Antlers;
use Tests\TestCase;

/**
 * Host-bound: a real Statamic host that installs the add-on renders the
 * `aether-seo::title` partial through the partial tag, with the add-on's
 * default titles config.
 *
 * This class extends the HOST application's `Tests\TestCase`, so it runs only
 * from the root of the host described in `docs/DEVELOPMENT.md`.
 *
 * @command  php artisan test vendor/uams-web/aether-seo/tests/Feature/HostRendersTitleTest.php
 */
final class HostRendersTitleTest extends TestCase
{
    /**
     * An entry's stored title is escaped into the element.
     */
    public function test_the_partial_renders_an_escaped_title(): void
    {
        // Render the partial as a layout includes it
        $html = trim((string) Antlers::parse('{{ partial:aether-seo::title }}', ['title' => 'Heart & <b>Vascular</b>', 'site' => ['name' => 'Host']], true));

        // Expect the escaped title
        $this->assertSame('<title>Heart &amp; Vascular</title>', $html);
    }

    /**
     * A tag archive collection renders its heading and the site name.
     */
    public function test_the_partial_renders_an_archive_heading(): void
    {
        // Render a tag archive entry's context
        $html = trim((string) Antlers::parse('{{ partial:aether-seo::title }}', ['collection' => ['handle' => 'post_tags'], 'title' => 'Grants', 'site' => ['name' => 'Host']], true));

        // Expect the heading and the site name
        $this->assertSame('<title>Posts Tagged with Grants | Host</title>', $html);
    }
}
