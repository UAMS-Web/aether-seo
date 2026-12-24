<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;
use Statamic\Assets\Asset;
use Statamic\Assets\AssetContainer as StatamicAssetContainer;
use Statamic\Facades\Antlers;
use Statamic\Facades\AssetContainer;
use Statamic\Facades\Stache;
use Statamic\Stache\Stores\Store;

/**
 * The social-image half of the `aether-seo::seo_meta` partial, against a real asset.
 *
 * An Antlers assignment reduces an asset to its augmented array, and passing that
 * array to `{{ glide }}` throws a `TypeError` that Glide's own handler does not
 * catch, failing every page with a social image. The `aether_seo:image` tag hands
 * the partial the asset id instead. These tests build the asset they need, so they
 * run wherever the suite runs.
 *
 * Each test gets its own disk root and asset-container directory under the system
 * temporary directory, so parallel workers never share files.
 *
 * @command  vendor/bin/pest tests/Integration/SeoMetaSocialImageTest.php
 */
beforeEach(function (): void {
    // Give this test its own disk and container directory
    $this->seoSocialRoot = sys_get_temp_dir().'/aether-seo-social-'.uniqid('', true);
    File::ensureDirectoryExists($this->seoSocialRoot.'/disk');
    config(['filesystems.disks.seo_social' => ['driver' => 'local', 'root' => $this->seoSocialRoot.'/disk']]);
    $store = Stache::store('asset-containers');
    if (! $store instanceof Store) {
        throw new RuntimeException('The asset-containers Stache store is missing.');
    }

    $store->directory($this->seoSocialRoot.'/containers');

    // Create the container and one small PNG on its disk
    $container = AssetContainer::make('seo_social');
    if (! $container instanceof StatamicAssetContainer) {
        throw new RuntimeException('The seo_social asset container was not made.');
    }

    $container->disk('seo_social');
    $container->title('SEO Social');
    $container->save();
    File::put($this->seoSocialRoot.'/disk/social.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==', true));
    $container->makeAsset('social.png')->save();
});

afterEach(function (): void {
    // Remove this test's files
    File::deleteDirectory($this->seoSocialRoot);
});

/**
 * The fixture asset's augmented array: the shape an Antlers assignment produces.
 *
 * @return array<array-key, mixed> The augmented asset.
 */
function seoSocialImageFixture(): array
{
    // Find the asset, failing loudly when the fixture is missing
    $asset = AssetContainer::find('seo_social')?->asset('social.png');
    if (! $asset instanceof Asset) {
        throw new RuntimeException('The seo_social fixture asset was not created.');
    }

    $augmented = $asset->toAugmentedArray();

    return is_array($augmented) ? $augmented : [];
}

/**
 * Render a partial file with the given context, trusted.
 *
 * @param  string  $path  The partial's path, relative to the repository root.
 * @param  array<string, mixed>  $context  The Antlers context.
 * @return string The rendered output.
 */
function seoSocialRender(string $path, array $context): string
{
    // Parse the file's template against the context
    return (string) Antlers::parse((string) file_get_contents(dirname(__DIR__, 2).'/'.$path), $context, true);
}

it('serves the social image from featured_image_16_9 through Glide', function (): void {
    // Render with the standard cover image
    $html = seoSocialRender('resources/views/seo_meta.antlers.html', ['featured_image_16_9' => seoSocialImageFixture(), 'title' => 'Page', 'site' => ['name' => 'UAMS'], 'permalink' => '/p']);

    // Expect both image tags filled with a Glide URL for the asset, and the large card
    expect($html)
        ->toMatch('#<meta property="og:image" content="[^"]*/img/asset/[^"]+">#')
        ->toMatch('#<meta name="twitter:image" content="[^"]*/img/asset/[^"]+">#')
        ->toContain('<meta name="twitter:card" content="summary_large_image">');
});

it('falls back to the single featured_image for the social image', function (): void {
    // Render with only the older single image
    $html = seoSocialRender('resources/views/seo_meta.antlers.html', ['featured_image' => seoSocialImageFixture(), 'title' => 'Page', 'site' => ['name' => 'UAMS'], 'permalink' => '/p']);

    // Expect the image tags filled
    expect($html)->toMatch('#<meta property="og:image" content="[^"]*/img/asset/[^"]+">#');
});

it('reads the image from the fields the config names', function (): void {
    // Name a site's own image field
    config(['aether-seo.head.image' => ['hero']]);

    // Render with the configured field and a default one
    $configured = seoSocialRender('resources/views/seo_meta.antlers.html', ['hero' => seoSocialImageFixture(), 'title' => 'P', 'site' => ['name' => 'UAMS']]);
    $default = seoSocialRender('resources/views/seo_meta.antlers.html', ['featured_image_16_9' => seoSocialImageFixture(), 'title' => 'P', 'site' => ['name' => 'UAMS']]);

    // Expect the configured field to feed the image, and the default no longer to
    expect($configured)->toContain('property="og:image"')
        ->and($default)->not->toContain('property="og:image"');
});

it('renders the same bytes as the site partial with a social image', function (): void {
    // Render both partials against one context carrying an image
    $context = ['featured_image_16_9' => seoSocialImageFixture(), 'excerpt' => 'Summary.', 'title' => 'Page', 'site' => ['name' => 'UAMS'], 'permalink' => '/p'];
    $site = seoSocialRender('tests/Fixtures/Host/_seo_meta.antlers.html', $context);
    $addon = seoSocialRender('resources/views/seo_meta.antlers.html', $context);

    // Expect identical output that carries the image
    expect($addon)->toBe($site)
        ->and($addon)->toContain('/img/asset/');
});
