<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Seo\Tests\Feature;

use Statamic\Facades\Antlers;
use Tests\TestCase;

/**
 * Host-bound: a real Statamic host that installs the add-on renders the
 * `aether-seo::canonical` partial through the partial tag, with the add-on's
 * default canonical config.
 *
 * This class extends the HOST application's `Tests\TestCase`, so it runs only
 * from the root of the host described in `docs/DEVELOPMENT.md`.
 *
 * @command  php artisan test vendor/uams-web/aether-seo/tests/Feature/HostRendersCanonicalTest.php
 */
final class HostRendersCanonicalTest extends TestCase
{
    /**
     * A stored override wins over the page's own URL in the booted host.
     */
    public function test_the_partial_honors_the_stored_override(): void
    {
        // Render the partial as a layout includes it
        $html = trim((string) Antlers::parse('{{ partial:aether-seo::canonical }}', [
            'robots_canonical_meta' => 'https://www.uams.edu/hand-set',
            'permalink' => 'https://host.test/p',
        ], true));

        // Expect the override as the canonical
        $this->assertSame('<link rel="canonical" href="https://www.uams.edu/hand-set">', $html);
    }

    /**
     * A page with no override is self-canonical.
     */
    public function test_the_partial_is_self_canonical_without_an_override(): void
    {
        // Render with only a permalink
        $html = trim((string) Antlers::parse('{{ partial:aether-seo::canonical }}', ['permalink' => 'https://host.test/p'], true));

        // Expect the page's own URL
        $this->assertSame('<link rel="canonical" href="https://host.test/p">', $html);
    }
}
