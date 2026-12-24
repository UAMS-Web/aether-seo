<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Seo;

use Statamic\Providers\AddonServiceProvider;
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

        // Expose the registered title formulas once every provider has booted
        $this->app->booted(static function (): void {
            app(DocumentTitles::class)->apply();
        });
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
