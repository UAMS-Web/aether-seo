<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Seo\Tests\Feature;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Host-bound: a real Statamic host that installs the add-on and defines no
 * `/robots.txt` route of its own gets the add-on's, ahead of Statamic's
 * front-end catch-all.
 *
 * This class extends the HOST application's `Tests\TestCase`, so it runs only
 * from the root of the host described in `docs/DEVELOPMENT.md`.
 *
 * @command  php artisan test vendor/uams-web/aether-seo/tests/Feature/HostServesRobotsTxtTest.php
 */
final class HostServesRobotsTxtTest extends TestCase
{
    /**
     * The route answers as plain text, ending in the sitemap index line.
     */
    public function test_the_host_serves_the_add_on_robots_txt(): void
    {
        // Request the path through the host's HTTP kernel
        $response = $this->get('/robots.txt');

        // Expect the add-on's route and a plain-text body ending in the sitemap line
        $response->assertOk()->assertHeader('Content-Type', 'text/plain; charset=utf-8');
        $this->assertNotNull(Route::getRoutes()->getByName('aether-seo.robots'));
        $this->assertMatchesRegularExpression('~(\A|\n\n)Sitemap: https?://\S+/sitemaps\.xml\n\z~', (string) $response->getContent());
    }
}
