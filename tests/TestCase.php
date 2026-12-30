<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Seo\Tests;

use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\File;
use Statamic\Addons\Manifest;
use Statamic\Facades\Stache;
use Statamic\Stache\Stores\Store;
use Statamic\Testing\AddonTestCase;
use UAMSWeb\Aether\Seo\ServiceProvider;
use UAMSWeb\Aether\Shared\ServiceProvider as SharedServiceProvider;

/**
 * Base class for the Integration suite: boots a minimal Statamic through
 * Orchestra Testbench with this add-on's provider registered.
 */
abstract class TestCase extends AddonTestCase
{
    /**
     * The add-on provider Statamic's test case registers before each test.
     *
     * @var string Class name of this add-on's service provider.
     */
    protected string $addonServiceProvider = ServiceProvider::class;

    /**
     * Register the shared add-on's provider after Statamic's own, so the
     * `aether-shared::` fields the SEO fieldsets import resolve, and give each
     * parallel worker its own add-on manifest.
     *
     * Testbench's workers share one application skeleton, and Testbench gives each
     * its own `services.php` and `packages.php` but not Statamic's `addons.php`.
     * On Windows two workers rewriting that file at once can fail with "Access is
     * denied" (UAMS-Web/aether-logo-list#89). Statamic reads `STATAMIC_ADDONS_CACHE`
     * when its provider registers, so it is set on every boot before that:
     * Testbench calls this method ahead of registering providers, while
     * `getEnvironmentSetUp()` runs after they have registered.
     *
     * @param  Application  $app  The application being configured.
     * @return array<int, class-string> The providers to register, in boot order.
     */
    #[\Override]
    protected function getPackageProviders($app)
    {
        // Point Statamic's add-on manifest at this worker's file, if any
        $manifest = self::addonsCachePath($_SERVER['TEST_TOKEN'] ?? null);
        if ($manifest !== null) {
            $_SERVER['STATAMIC_ADDONS_CACHE'] = $manifest;
        }

        return [...parent::getPackageProviders($app), SharedServiceProvider::class];
    }

    /**
     * Give each parallel worker its own license-check cache, after Statamic's
     * test case sets the shared one.
     *
     * Every authenticated Control Panel page asks Statamic's license check, which
     * takes a file lock in the `outpost` cache store. Statamic's `AddonTestCase`
     * points that store at one directory for every worker, so on Windows a worker
     * opening the lock file while another holds it fails with "Permission denied",
     * failing whichever test was rendering a page (UAMS-Web/aether-multisite-forms#126). A directory per worker
     * keeps the lock and the cached response apart, and still keeps the response
     * between tests, so the check does not reach the network on every test.
     *
     * Statamic sets the store here rather than in `defineEnvironment()`, which runs
     * first, so the override must follow the parent call.
     *
     * @param  Application  $app  The application being configured.
     */
    #[\Override]
    protected function getEnvironmentSetUp($app): void
    {
        // Let Statamic's test case configure the environment first
        parent::getEnvironmentSetUp($app);

        // List the shared add-on beside this one, which Statamic's test case does not, so its
        // `aether-shared::` fieldset namespace registers as it does in a host
        $manifest = $app->make(Manifest::class);
        $manifest->manifest = [
            ...($manifest->manifest ?? []),
            'uams-web/aether-shared' => [
                'id' => 'uams-web/aether-shared',
                'slug' => null,
                'version' => 'dev-main',
                'namespace' => 'UAMSWeb\\Aether\\Shared',
                'autoload' => 'src/',
                'provider' => SharedServiceProvider::class,
            ],
        ];

        // Point the license-check cache at this worker's directory, if any
        $path = self::outpostCachePath($_SERVER['TEST_TOKEN'] ?? null);
        if ($path !== null) {
            $app['config']->set('cache.stores.outpost.path', $path);
        }

        // Point the local search index at this worker's directory, if any: saving an entry
        // writes the index, and two workers creating one shared directory race (#52)
        $search = self::searchIndexPath($_SERVER['TEST_TOKEN'] ?? null);
        if ($search !== null) {
            $app['config']->set('statamic.search.drivers.local.path', $search);
        }
    }

    /**
     * The local search index directory for a parallel worker token, or null
     * outside a parallel run.
     *
     * @param  mixed  $token  The parallel worker token, or null outside a parallel run.
     * @return ?string The worker's search index directory, or null without a usable token.
     */
    public static function searchIndexPath(mixed $token): ?string
    {
        return is_string($token) || is_int($token) ? storage_path("statamic/search-{$token}") : null;
    }

    /**
     * The license-check cache directory for a parallel worker token, or null
     * outside a parallel run.
     *
     * @param  mixed  $token  The parallel worker token, or null outside a parallel run.
     * @return ?string The worker's cache directory, or null without a usable token.
     */
    public static function outpostCachePath(mixed $token): ?string
    {
        return is_string($token) || is_int($token) ? storage_path("framework/cache/outpost-data-{$token}") : null;
    }

    /**
     * The add-on manifest path for a parallel worker token, or null outside a
     * parallel run. It is relative to the application's base path, because
     * Statamic treats a Windows drive path as relative.
     *
     * @param  mixed  $token  The parallel worker token, or null outside a parallel run.
     * @return ?string The worker's manifest path, or null without a usable token.
     */
    public static function addonsCachePath(mixed $token): ?string
    {
        return is_string($token) || is_int($token) ? "bootstrap/cache/test_{$token}_addons.php" : null;
    }

    /**
     * Give the application an encryption key, which a Control Panel request
     * needs for its session, and register the REST and GraphQL routes.
     *
     * @param  Application  $app  The application being configured.
     */
    protected function defineEnvironment($app): void
    {
        // Set an encryption key for the session
        $app['config']->set('app.key', 'base64:'.base64_encode(str_repeat('k', 32)));

        // Statamic registers the REST and GraphQL routes while booting, and only when
        // enabled, so they are enabled here; which resources they expose, and the Pro
        // edition they require, are read per request and left to each test.
        $app['config']->set('statamic.api.enabled', true);
        $app['config']->set('statamic.graphql.enabled', true);
    }

    /**
     * Store the collections, entries and globals this test saves in a directory of its own.
     *
     * Statamic's test case points the Stache at `tests/__fixtures__/content`, one
     * directory every test and every parallel worker shares, and nothing empties
     * it, so an entry one test saves is still there for the next test and the
     * next run. A test that saves any of them calls this first; the
     * directory is deleted when the test's application is torn down.
     *
     * @return string The directory the content is written under.
     */
    protected function useTemporaryContent(): string
    {
        // Point the stores at a fresh directory under the system temporary directory
        $root = sys_get_temp_dir().'/aether-seo-content-'.uniqid('', true);
        $directories = ['collections' => 'collections', 'entries' => 'collections', 'globals' => 'globals', 'global-variables' => 'globals'];
        foreach ($directories as $store => $directory) {
            $found = Stache::store($store);
            if ($found instanceof Store) {
                $found->directory($root.'/'.$directory);
            }
        }

        // Keep the noindex markers a saved global writes there too, not in the shared storage directory
        config(['aether-seo.robots.files.marker_path' => $root.'/markers']);

        // Delete it once the test is done
        $this->beforeApplicationDestroyed(static function () use ($root): void {
            File::deleteDirectory($root);
        });

        return $root;
    }
}
