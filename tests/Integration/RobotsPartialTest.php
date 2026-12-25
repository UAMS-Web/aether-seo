<?php

declare(strict_types=1);

use Statamic\Entries\Entry as StatamicEntry;
use Statamic\Facades\Antlers;
use Statamic\Facades\Collection;
use Statamic\Facades\Entry;
use Statamic\Facades\GlobalSet;
use Statamic\Facades\Site;
use Statamic\Fields\Value;
use Statamic\Globals\GlobalSet as StatamicGlobalSet;
use Statamic\Globals\Variables;
use UAMSWeb\Aether\Seo\Robots\MetaRobots;

/**
 * The `aether-seo::robots` partial and {@see MetaRobots} behind it: the entry's
 * `robots_*_meta` toggles combined into one tag, the site-wide setting that wins
 * over them, and a localization inheriting its origin's toggles.
 *
 * @command  vendor/bin/pest tests/Integration/RobotsPartialTest.php
 */
beforeEach(function (): void {
    // Keep the globals and entries this file saves out of the shared fixture directory
    $this->useTemporaryContent();
});

/**
 * Render the add-on's robots partial with the given context, trusted.
 *
 * @param  array<array-key, mixed>  $context  The Antlers context.
 * @return string The rendered output, trimmed.
 */
function robotsRender(array $context): string
{
    // Parse the partial against the context
    return trim((string) Antlers::parse((string) file_get_contents(dirname(__DIR__, 2).'/resources/views/robots.antlers.html'), $context, true));
}

/**
 * Save the site-settings global with the given values per site.
 *
 * Every site after the first is localized from the first, so a site whose
 * values leave a field out reads the first site's value.
 *
 * @param  array<string, array<string, mixed>>  $bySite  Values keyed by site handle, the origin site first.
 * @param  string  $handle  The global set handle.
 */
function robotsSiteSettings(array $bySite, string $handle = 'uams_multisite_settings'): void
{
    // Make the set in every given site, each localized from the first
    $set = GlobalSet::make($handle);
    if (! $set instanceof StatamicGlobalSet) {
        throw new RuntimeException('The global set was not made.');
    }

    $handles = array_keys($bySite);
    $set->title('Site settings');
    $set->sites(array_map(static fn (string $site): ?string => $site === $handles[0] ? null : $handles[0], array_combine($handles, $handles)));
    $set->save();

    // Save each site's values on it
    foreach ($bySite as $site => $data) {
        $variables = $set->makeLocalization($site);
        if (! $variables instanceof Variables) {
            throw new RuntimeException('The global variables were not made.');
        }

        $variables->data($data);
        $variables->save();
    }
}

/**
 * Turn on a second site and let a `pages` collection publish in both.
 */
function robotsTwoSites(): void
{
    // Add the second site
    config(['statamic.system.multisite' => true]);
    Site::setSites([
        'default' => ['name' => 'Main', 'url' => '/', 'locale' => 'en_US'],
        'second' => ['name' => 'Second', 'url' => '/second/', 'locale' => 'en_US'],
    ]);

    // Save a collection that publishes in both
    $collection = Collection::make('pages');
    $collection->routes('/{slug}');
    $collection->sites(['default', 'second']);
    $collection->save();
}

/**
 * Save a page in the given site, optionally as a localization of another.
 *
 * @param  string  $id  The entry id and slug.
 * @param  array<string, mixed>  $data  The entry's own values.
 * @param  string  $site  The site handle.
 * @param  StatamicEntry|null  $origin  The entry this one localizes, if any.
 * @return StatamicEntry The saved entry.
 */
function robotsPage(string $id, array $data, string $site = 'default', ?StatamicEntry $origin = null): StatamicEntry
{
    // Make and save the entry
    $entry = Entry::make();
    if (! $entry instanceof StatamicEntry) {
        throw new RuntimeException('The entry was not made.');
    }

    $entry->id($id);
    $entry->collection('pages');
    $entry->locale($site);
    $entry->slug($id);
    $entry->data($data);
    $entry->published(true);
    if ($origin instanceof StatamicEntry) {
        $entry->origin($origin);
    }

    $entry->save();

    return $entry;
}

/**
 * An entry's augmented values, as the page's Antlers context carries them.
 *
 * @param  StatamicEntry  $entry  The entry.
 * @return array<array-key, mixed> The augmented values.
 */
function robotsContext(StatamicEntry $entry): array
{
    // Augment the entry and check the shape
    $context = $entry->toAugmentedArray();
    if (! is_array($context)) {
        throw new RuntimeException('The entry did not augment to an array.');
    }

    return $context;
}

it('writes noindex alone for an entry with only the noindex toggle on', function (): void {
    // Render an entry with only noindex set
    $html = robotsRender(['robots_index_meta' => true, 'robots_follow_meta' => false]);

    // Expect the one directive
    expect($html)->toBe('<meta name="robots" content="noindex">');
});

it('writes each directive from its own toggle', function (string $field, string $directive): void {
    // Render an entry with one toggle on
    $html = robotsRender([$field => true]);

    // Expect that directive alone
    expect($html)->toBe('<meta name="robots" content="'.$directive.'">');
})->with([
    'noindex' => ['robots_index_meta', 'noindex'],
    'nofollow' => ['robots_follow_meta', 'nofollow'],
    'noimageindex' => ['robots_imageindex_meta', 'noimageindex'],
    'noarchive' => ['robots_archive_meta', 'noarchive'],
    'nosnippet' => ['robots_snippet_meta', 'nosnippet'],
]);

it('combines several directives into one tag in the documented order', function (): void {
    // Render an entry with every toggle on, given in an order unlike the output's
    $html = robotsRender([
        'robots_snippet_meta' => true,
        'robots_archive_meta' => true,
        'robots_odp_meta' => true,
        'robots_imageindex_meta' => true,
        'robots_follow_meta' => true,
        'robots_index_meta' => true,
    ]);

    // Expect one tag, in the fixed order, without noodp
    expect($html)->toBe('<meta name="robots" content="noindex, nofollow, noimageindex, noarchive, nosnippet">')
        ->and(substr_count($html, '<meta'))->toBe(1);
});

it('writes nothing when no directive is set and the site setting is off', function (array $context): void {
    // Store the site setting off
    robotsSiteSettings(['default' => ['discourage_indexing' => false]]);

    // Expect no tag
    expect(robotsRender($context))->toBe('');
})->with([
    'no robots values' => [['title' => 'A page']],
    'every toggle off' => [array_fill_keys(array_values(MetaRobots::DIRECTIVES), false)],
    'only noodp on' => [['robots_odp_meta' => true]],
]);

it('reads toggles through a field Value and accepts the spellings an import leaves', function (mixed $on, mixed $off): void {
    // Render one toggle on and one off in the given form
    $html = robotsRender(['robots_index_meta' => $on, 'robots_follow_meta' => $off]);

    // Expect only the toggle that is on
    expect($html)->toBe('<meta name="robots" content="noindex">');
})->with([
    'field values' => [new Value(true), new Value(false)],
    'string one and zero' => ['1', '0'],
    'integer one and zero' => [1, 0],
    'words' => ['true', 'false'],
    'array is not on' => [true, ['1']],
    'null is not on' => [true, null],
]);

it('writes noindex, nofollow on every page while the site setting is on, whatever the entry stores', function (array $context): void {
    // Store the site setting on
    robotsSiteSettings(['default' => ['discourage_indexing' => true]]);

    // Expect the site-wide pair alone
    expect(robotsRender($context))->toBe('<meta name="robots" content="noindex, nofollow">');
})->with([
    'no robots values' => [[]],
    'other directives' => [['robots_snippet_meta' => true, 'robots_archive_meta' => true]],
    'the same directives' => [['robots_index_meta' => true, 'robots_follow_meta' => true]],
]);

it('reads the site setting for the current site only', function (): void {
    // Two sites, with indexing discouraged on the second only
    robotsTwoSites();
    robotsSiteSettings(['default' => ['discourage_indexing' => false], 'second' => ['discourage_indexing' => true]]);

    // Render on each site
    Site::setCurrent('default');
    $default = robotsRender(['robots_snippet_meta' => true]);
    Site::setCurrent('second');
    $second = robotsRender(['robots_snippet_meta' => true]);

    // Expect the entry's directive on the first and the site-wide pair on the second
    expect($default)->toBe('<meta name="robots" content="nosnippet">')
        ->and($second)->toBe('<meta name="robots" content="noindex, nofollow">');
});

it('lets a site without its own setting inherit its origin site setting', function (): void {
    // Two sites, with indexing discouraged on the origin and no value on the second
    robotsTwoSites();
    robotsSiteSettings(['default' => ['discourage_indexing' => true], 'second' => []]);

    // Render on the second site
    Site::setCurrent('second');

    // Expect the origin's site-wide pair
    expect(robotsRender(['robots_snippet_meta' => true]))->toBe('<meta name="robots" content="noindex, nofollow">');
});

it('writes only the entry directives on a site the setting global is not localized for', function (): void {
    // Two sites, with the global made for the default site only and discouraging indexing there
    robotsTwoSites();
    robotsSiteSettings(['default' => ['discourage_indexing' => true]]);

    // Render on the second site
    Site::setCurrent('second');

    // Expect the entry's own directive
    expect(robotsRender(['robots_snippet_meta' => true]))->toBe('<meta name="robots" content="nosnippet">');
});

it('reads the site setting from the global and field the config names', function (): void {
    // Name another global and field, and store the toggle on only there
    config(['aether-seo.robots.meta_global' => 'seo', 'aether-seo.robots.meta_discourage_field' => 'hide_site']);
    robotsSiteSettings(['default' => ['hide_site' => true]], 'seo');
    robotsSiteSettings(['default' => ['discourage_indexing' => false]]);

    // Expect the site-wide pair
    expect(robotsRender([]))->toBe('<meta name="robots" content="noindex, nofollow">');
});

it('skips the site setting when the config names no global or no field', function (string $key): void {
    // Store the toggle on, then clear one of the handles
    robotsSiteSettings(['default' => ['discourage_indexing' => true]]);
    config(['aether-seo.robots.'.$key => null]);

    // Expect the entry's own directives
    expect(robotsRender(['robots_archive_meta' => true]))->toBe('<meta name="robots" content="noarchive">');
})->with(['meta_global', 'meta_discourage_field']);

it('writes nothing from the site setting when the configured global does not exist', function (): void {
    // No global set saved at all
    expect(robotsRender([]))->toBe('');
});

it('lets a localization without its own values inherit its origin directives', function (): void {
    // An origin with two toggles on, and a localization that stores none
    robotsTwoSites();
    $origin = robotsPage('origin', ['title' => 'Origin', 'robots_index_meta' => true, 'robots_snippet_meta' => true]);
    $localization = robotsPage('local', ['title' => 'Local'], 'second', $origin);

    // Render the localization from its augmented values
    Site::setCurrent('second');
    $html = robotsRender(robotsContext($localization));

    // Expect the origin's directives
    expect($html)->toBe('<meta name="robots" content="noindex, nosnippet">');
});

it('lets a localization override an inherited directive with its own value', function (): void {
    // An origin with noindex on, and a localization that turns it off and adds nofollow
    robotsTwoSites();
    $origin = robotsPage('origin', ['title' => 'Origin', 'robots_index_meta' => true]);
    $localization = robotsPage('local', ['title' => 'Local', 'robots_index_meta' => false, 'robots_follow_meta' => true], 'second', $origin);

    // Render the localization from its augmented values
    Site::setCurrent('second');
    $html = robotsRender(robotsContext($localization));

    // Expect the localization's own values
    expect($html)->toBe('<meta name="robots" content="nofollow">');
});

it('serves the partial under the add-on view namespace', function (): void {
    // Render the namespaced partial through Antlers, the way a host layout includes it
    $html = trim((string) Antlers::parse('{{ partial:aether-seo::robots }}', ['robots_follow_meta' => true], true));

    // Expect the tag
    expect($html)->toBe('<meta name="robots" content="nofollow">');
});
