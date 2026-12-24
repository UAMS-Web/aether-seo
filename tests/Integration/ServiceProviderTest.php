<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\View;
use Illuminate\View\FileViewFinder;
use Statamic\Facades\Addon;
use Statamic\Fields\FieldsetRepository;
use UAMSWeb\Aether\Seo\ServiceProvider;

/**
 * The add-on boots inside a minimal Statamic.
 *
 * @command  vendor/bin/pest tests/Integration/ServiceProviderTest.php
 */
it('is discovered by Statamic as an add-on', function (): void {
    // Expect the add-on among those Statamic booted
    expect(Addon::all()->map->package()->all())->toContain('uams-web/aether-seo');
});

it('publishes its config file under the tag the README names', function (): void {
    // Read the paths published under the config tag
    $paths = ServiceProvider::pathsToPublish(null, 'aether-seo-config');

    // Expect the package config to publish to the app's config directory
    expect(array_map(realpath(...), array_keys($paths)))->toBe([realpath(__DIR__.'/../../config/aether-seo.php')])
        ->and(array_values($paths))->toBe([config_path('aether-seo.php')]);
});

it('registers the aether-seo view namespace on the resources/views directory', function (): void {
    // Read the directories the view finder holds for each namespace
    $finder = View::getFinder();
    $hints = $finder instanceof FileViewFinder ? $finder->getHints() : [];

    // Resolve each directory registered for the namespace
    $directories = array_map(
        fn (mixed $path): string|false => is_string($path) ? realpath($path) : false,
        is_array($hints['aether-seo'] ?? null) ? $hints['aether-seo'] : [],
    );

    // Expect the namespace to point at the package's views directory
    expect($directories)->toContain(realpath(__DIR__.'/../../resources/views'));
});

it('registers the aether-seo fieldset namespace on the resources/fieldsets directory', function (): void {
    // Read the namespaces the fieldset repository holds, which it exposes no reader for
    $repository = app(FieldsetRepository::class);
    $hints = new ReflectionProperty($repository, 'hints')->getValue($repository);
    $directory = is_array($hints) && is_string($hints['aether-seo'] ?? null) ? realpath($hints['aether-seo']) : null;

    // Expect the namespace to point at the package's fieldsets directory
    expect($directory)->toBe(realpath(__DIR__.'/../../resources/fieldsets'));
});

it('merges the config sections the later tickets fill in', function (): void {
    // Expect each section to be present under the add-on's handle, in order
    expect(array_keys((array) config('aether-seo')))->toBe(['titles', 'head', 'canonical', 'robots', 'sitemap', 'audit']);
});

it('fills the keys a published config section leaves out, and keeps the host values', function (): void {
    // A host config published before the head section gained keys, with one key of its own
    config(['aether-seo.head' => ['keywords' => []], 'aether-seo.titles' => 'not a section']);

    // Boot the provider again, as a request would
    $provider = app()->getProvider(ServiceProvider::class);
    if (! $provider instanceof ServiceProvider) {
        throw new RuntimeException('The add-on provider is not registered.');
    }

    $provider->bootAddon();

    // Expect the missing defaults added, the host's key kept, and a non-section left alone
    expect(config('aether-seo.head.description'))->toBe(['excerpt', 'bio_short', 'spotlight_auto_excerpt'])
        ->and(config('aether-seo.head.image'))->toBe(['featured_image_16_9', 'featured_image', 'spotlight_featured_image'])
        ->and(config('aether-seo.head.keywords'))->toBe([])
        ->and(config('aether-seo.titles'))->toBe('not a section');
});

it('fills the Sitemapamic collections from the handles in the list, and lets a published file win', function (): void {
    // A published Sitemapamic file in a config directory of this test's own, and a collection list with entries that are not handles
    $directory = sys_get_temp_dir().'/aether-seo-config-'.uniqid('', true);
    File::ensureDirectoryExists($directory);
    File::put($directory.'/sitemapamic.php', "<?php\n\nreturn ['taxonomies' => ['topics']];\n");
    $this->beforeApplicationDestroyed(static function () use ($directory): void {
        File::deleteDirectory($directory);
    });
    app()->useConfigPath($directory);
    config(['aether-seo.sitemap.collections' => [5, '', 'pages'], 'sitemapamic' => ['taxonomies' => ['topics']]]);

    // Fill the settings again, as the booted callback does
    $provider = app()->getProvider(ServiceProvider::class);
    if (! $provider instanceof ServiceProvider) {
        throw new RuntimeException('The add-on provider is not registered.');
    }

    new ReflectionMethod($provider, 'mergeSitemapamicDefaults')->invoke($provider);

    // Expect only the handle listed, and the value the published file sets kept
    expect(config('sitemapamic.collections'))->toBe(['pages'])
        ->and(config('sitemapamic.taxonomies'))->toBe(['topics']);
});

it('registers the audit command', function (): void {
    // Expect Artisan to know the command
    expect(array_key_exists('seo:audit', Artisan::all()))->toBeTrue();
});
