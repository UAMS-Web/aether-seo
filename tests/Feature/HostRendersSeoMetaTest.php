<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Seo\Tests\Feature;

use Statamic\Facades\Antlers;
use Tests\TestCase;

/**
 * Host-bound: a real Statamic host that installs the add-on renders the
 * `aether-seo::seo_meta` partial through the partial tag, with the add-on's
 * default head config.
 *
 * This class extends the HOST application's `Tests\TestCase`, so it runs only
 * from the root of the host described in `docs/DEVELOPMENT.md`.
 *
 * @command  php artisan test vendor/uams-web/aether-seo/tests/Feature/HostRendersSeoMetaTest.php
 */
final class HostRendersSeoMetaTest extends TestCase
{
    /**
     * The partial resolves under the add-on's namespace and writes the head tags.
     */
    public function test_the_partial_renders_the_head_tags(): void
    {
        // Render the partial as a layout includes it
        $html = (string) Antlers::parse('{{ partial:aether-seo::seo_meta }}', [
            'excerpt' => 'A host summary.',
            'title' => 'Host page',
            'site' => ['name' => 'Host'],
            'permalink' => 'https://host.test/p',
        ], true);

        // Expect the description, Open Graph and Twitter tags
        $this->assertStringContainsString('<meta name="description" content="A host summary.">', $html);
        $this->assertStringContainsString('<meta property="og:title" content="Host page">', $html);
        $this->assertStringContainsString('<meta property="og:url" content="https://host.test/p">', $html);
        $this->assertStringContainsString('<meta name="twitter:card" content="summary">', $html);
    }

    /**
     * The tag reads the default description chain from the published config.
     */
    public function test_the_tag_reads_the_default_chain(): void
    {
        // Expect the add-on's head config to be merged into the host
        $this->assertSame(['excerpt', 'bio_short', 'spotlight_auto_excerpt'], config('aether-seo.head.description'));
    }
}
