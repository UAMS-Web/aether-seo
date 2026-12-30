<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Seo;

use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Statamic\Events\GlobalSetDeleted;
use Statamic\Events\GlobalSetSaved;
use Statamic\Events\GlobalVariablesDeleted;
use Statamic\Events\GlobalVariablesSaved;
use Statamic\Events\SiteDeleted;
use Statamic\Events\SiteSaved;
use Statamic\Providers\AddonServiceProvider;
use UAMSWeb\Aether\Seo\Console\AuditCommand;
use UAMSWeb\Aether\Seo\Console\NoindexMarkersCommand;
use UAMSWeb\Aether\Seo\Http\Controllers\RobotsController;
use UAMSWeb\Aether\Seo\Http\Controllers\SitemapIndexController;
use UAMSWeb\Aether\Seo\Http\NoindexFileResponse;
use UAMSWeb\Aether\Seo\Robots\SyncNoindexMarkers;
use UAMSWeb\Aether\Seo\Sitemaps\SitemapamicDefaults;
use UAMSWeb\Aether\Seo\Sitemaps\SitemapInclusionRules;
use UAMSWeb\Aether\Seo\Titles\DocumentTitles;

/**
 * Service provider for the add-on.
 *
 * The host application discovers it through `extra.laravel.providers` in
 * `composer.json`. Register the add-on's tags, fieldtypes, listeners, routes and
 * the like here, using the properties `AddonServiceProvider` documents, or in
 * `bootAddon()` for anything that needs Statamic booted first.
 */
class ServiceProvider extends AddonServiceProvider
{
    /**
     * The namespace the add-on's views load under, so a template reads one as
     * `aether-seo::<view>`. Statamic registers it only while `resources/views`
     * exists.
     *
     * @var string
     */
    protected $viewNamespace = 'aether-seo';

    /**
     * The namespace the add-on's fieldsets load under, so a blueprint imports one
     * as `aether-seo::<fieldset>`. Statamic registers it only while
     * `resources/fieldsets` exists.
     *
     * @var string
     */
    protected $fieldsetNamespace = 'aether-seo';

    /**
     * The Vite build of the Control Panel assets. `input` and `publicDirectory`
     * must match `vite.config.js`; the built files are committed under
     * `resources/dist`.
     *
     * @var array{input: list<string>, publicDirectory: string}
     */
    // A property default holds no executable line, so coverage reports each item as uncovered
    // although tests/Unit/ViteBuildTest.php pins the whole array against vite.config.js.
    // The one marker below removes all four item mutants, for that one reason.
    // check-mutate-ignore-breadth reports a marker that removes more than one, so it is recorded
    // in tests/mutate-ignore-breadth.baseline.json; remove that entry when the marker goes.
    // @pest-mutate-ignore: RemoveArrayItem
    protected $vite = [
        'input' => [
            'resources/js/cp.js',
            'resources/css/cp.css',
        ],
        'publicDirectory' => 'resources/dist',
    ];

    /**
     * Boot the add-on once Statamic has booted.
     */
    public function bootAddon(): void
    {
        // Fill each config section's missing keys from the add-on's defaults
        $this->mergeSectionDefaults();

        // Register the Artisan commands, which Artisan resolves only when it starts
        $this->commands([AuditCommand::class, NoindexMarkersCommand::class]);

        // Keep the noindex markers in step with the settings, and cover resized images
        Event::listen([
            GlobalSetSaved::class, GlobalSetDeleted::class,
            GlobalVariablesSaved::class, GlobalVariablesDeleted::class,
            SiteSaved::class, SiteDeleted::class,
        ], SyncNoindexMarkers::class);
        Event::listen(RequestHandled::class, NoindexFileResponse::class);

        // Expose the registered title formulas once every provider has booted
        $this->app->booted(static function (): void {
            app(DocumentTitles::class)->apply();
        });

        // Expose the sitemap inclusion gates and registered rules once every provider has booted
        $this->app->booted(static function (): void {
            app(SitemapInclusionRules::class)->apply();
        });

        // Fill the Sitemapamic settings the host leaves out, once every provider's config is merged
        $this->app->booted(function (): void {
            $this->mergeSitemapamicDefaults();
        });

        // Serve robots.txt and the sitemap index from Statamic's web routes, which load after the host's
        $this->registerWebRoutes(static function (): void {
            self::registerRouteUnlessServed('robots.txt', 'aether-seo.robots.txt_route', RobotsController::class, 'aether-seo.robots');
            self::registerRouteUnlessServed('sitemaps.xml', 'aether-seo.sitemap.index_route', SitemapIndexController::class, 'aether-seo.sitemap-index');
        });
    }

    /**
     * Register a root route unless its config switch is off or the host has its own.
     *
     * Statamic adds an add-on's web routes once every provider has booted, after a
     * host's own route files have loaded, so a host route for the path is already
     * known here. Laravel keeps the last route registered for a method and path, so
     * registering a second one would replace the host's.
     *
     * @param  string  $uri  The path, without a leading slash.
     * @param  string  $switch  The config key that turns the route off when false.
     * @param  class-string  $controller  The invokable controller.
     * @param  string  $name  The route name.
     */
    private static function registerRouteUnlessServed(string $uri, string $switch, string $controller, string $name): void
    {
        // Leave the path alone when the host turned the route off or serves it itself
        if (config($switch) === false || self::hostServes($uri)) {
            return;
        }

        Route::get($uri, $controller)->name($name);
    }

    /**
     * Fill the Sitemapamic settings the host's own config file leaves out.
     *
     * A cached configuration already holds the result, since `config:cache` boots
     * the application, so this runs only while the config files are being read.
     */
    private function mergeSitemapamicDefaults(): void
    {
        if ($this->app->configurationIsCached()) {
            return;
        }

        // Read the host's published file, if any, and the add-on's collection list
        $path = $this->app->configPath('sitemapamic.php');
        $host = is_file($path) ? require $path : [];
        $current = config('sitemapamic');
        $collections = config('aether-seo.sitemap.collections');
        $list = [];
        foreach (is_array($collections) ? $collections : [] as $handle) {
            if (is_string($handle) && $handle !== '') {
                $list[] = $handle;
            }
        }

        config(['sitemapamic' => SitemapamicDefaults::apply(is_array($current) ? $current : [], is_array($host) ? $host : [], $list)]);
    }

    /**
     * Whether a GET route for the path is already registered, on any domain.
     *
     * @param  string  $uri  The route path, without a leading slash.
     * @return bool True when the host or another package already serves it.
     */
    private static function hostServes(string $uri): bool
    {
        // Look through every GET route registered so far
        foreach (Route::getRoutes()->get('GET') as $route) {
            if ($route->uri() === $uri) {
                return true;
            }
        }

        return false;
    }

    /**
     * Fill the keys a host's config sections leave out from the add-on's defaults.
     *
     * Statamic merges the add-on's config by top-level section only, so a host that
     * published the file before a section gained keys keeps the older, shorter
     * section and would see none of the new defaults. A key the host sets, an empty
     * list included, still wins.
     */
    private function mergeSectionDefaults(): void
    {
        // Read the add-on's own defaults and the merged config
        $defaults = require __DIR__.'/../config/aether-seo.php';
        $config = config('aether-seo');
        // The add-on's own file always returns an array, so the second test alone decides; and a
        // config that is not an array is written back unchanged either way.
        // @pest-mutate-ignore: BooleanOrToBooleanAnd
        if (! is_array($defaults) || ! is_array($config)) {
            return;
        }

        // Add each default key a section is missing, keeping the host's values
        foreach ($defaults as $section => $keys) {
            if (is_array($keys) && is_array($config[$section] ?? null)) {
                $config[$section] += $keys;
            }
        }

        config(['aether-seo' => $config]);
    }
}
