<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Log;
use Statamic\Contracts\Entries\CollectionRepository;
use Statamic\Entries\Entry as StatamicEntry;
use Statamic\Facades\Collection;
use Statamic\Facades\Entry;
use Statamic\Structures\CollectionStructure;
use Statamic\Structures\Tree;
use UAMSWeb\Aether\Seo\Sitemaps\SitemapamicDefaults;
use UAMSWeb\Aether\Seo\Sitemaps\SitemapInclusion;
use UAMSWeb\Aether\Seo\Sitemaps\SitemapInclusionRules;

/**
 * The `meta_include_in_xml_sitemap` computed the add-on registers per collection:
 * the configured status and route gates, and the rules packages register.
 *
 * Ported from the host's registrar and collection inclusion tests. The registry is
 * applied when the application boots, so each test configures it and applies it again.
 *
 * @command  vendor/bin/pest tests/Integration/SitemapInclusionRulesTest.php
 */
beforeEach(function (): void {
    // Keep this test's collections and entries in a directory of its own
    $this->useTemporaryContent();

    // Routed collections for the status gate and the route gate, and one with no route
    foreach (['pages' => '/{slug}', 'posts' => '/news/{slug}', 'post_tags' => '/tags/{slug}', 'people' => '/people/{slug}'] as $handle => $route) {
        $collection = Collection::make($handle);
        $collection->routes($route);
        $collection->save();
    }

    $withoutRoute = Collection::make('post_categories');
    $withoutRoute->save();
});

/**
 * Save an entry in a collection.
 *
 * @param  string  $collection  The collection handle.
 * @param  string  $id  The entry id and slug.
 * @param  array<string, mixed>  $data  The entry data.
 * @return StatamicEntry The saved entry.
 */
function sitemapInclusionEntry(string $collection, string $id, array $data = []): StatamicEntry
{
    // Make and save the entry
    $entry = Entry::make();
    if (! $entry instanceof StatamicEntry) {
        throw new RuntimeException('The entry was not made.');
    }

    $entry->id($id);
    $entry->collection($collection);
    $entry->slug($id);
    $entry->data($data);
    $entry->save();

    return $entry;
}

/**
 * The computed inclusion value for an entry.
 *
 * @param  StatamicEntry  $entry  The entry.
 * @return mixed The computed value, or null when no computed is registered.
 */
function sitemapInclusionValue(StatamicEntry $entry): mixed
{
    return $entry->getComputed(SitemapamicDefaults::INCLUDE_HANDLE);
}

it('gates a status collection on Editors Only, password protection and the editor toggle', function (string $collection): void {
    app(SitemapInclusionRules::class)->apply();

    expect(sitemapInclusionValue(sitemapInclusionEntry($collection, $collection.'-public')))->toBeTrue()
        ->and(sitemapInclusionValue(sitemapInclusionEntry($collection, $collection.'-on', [SitemapInclusion::EDITOR_TOGGLE_HANDLE => true])))->toBeTrue()
        ->and(sitemapInclusionValue(sitemapInclusionEntry($collection, $collection.'-private', ['editors_only' => true, SitemapInclusion::EDITOR_TOGGLE_HANDLE => true])))->toBeFalse()
        ->and(sitemapInclusionValue(sitemapInclusionEntry($collection, $collection.'-locked', ['password_protected' => true, SitemapInclusion::EDITOR_TOGGLE_HANDLE => true])))->toBeFalse()
        ->and(sitemapInclusionValue(sitemapInclusionEntry($collection, $collection.'-off', [SitemapInclusion::EDITOR_TOGGLE_HANDLE => false])))->toBeFalse();
})->with(['pages', 'posts']);

it('lists a route-gated entry only when the uri index resolves it', function (): void {
    app(SitemapInclusionRules::class)->apply();

    // A tag has a route; a category collection has none, so its entries have no indexed URI
    expect(sitemapInclusionValue(sitemapInclusionEntry('post_tags', 'routed-tag')))->toBeTrue()
        ->and(sitemapInclusionValue(sitemapInclusionEntry('post_categories', 'category-without-route')))->toBeFalse();
});

it('leaves out a structured entry the uri index lacks, though uri() gives it one', function (): void {
    // A structured, routed collection: an entry saved with no place in the tree has no indexed URI
    $categories = Collection::findByHandle('post_categories');
    if (! $categories instanceof Statamic\Entries\Collection) {
        throw new RuntimeException('The collection was not found.');
    }

    $categories->routes('/category/{parent_uri}/{slug}');
    $categories->structureContents(['max_depth' => 3]);
    $categories->save();

    app(SitemapInclusionRules::class)->apply();

    $placed = sitemapInclusionEntry('post_categories', 'placed');
    $structure = $categories->structure();
    $tree = $structure instanceof CollectionStructure ? $structure->in('default') : null;
    if (! $tree instanceof Tree) {
        throw new RuntimeException('The tree was not found.');
    }

    $tree->tree([['entry' => 'placed']]);
    $tree->save();

    $orphan = sitemapInclusionEntry('post_categories', 'orphan');

    // Expect the placed entry listed, and the orphan left out although uri() would list it
    expect(sitemapInclusionValue($placed))->toBeTrue()
        ->and($orphan->uri())->toBe('/category/orphan')
        ->and(sitemapInclusionValue($orphan))->toBeFalse();
});

it('ignores the status fields on a route-gated collection', function (): void {
    app(SitemapInclusionRules::class)->apply();

    expect(sitemapInclusionValue(sitemapInclusionEntry('post_tags', 'private-tag', ['editors_only' => true])))->toBeTrue();
});

it('registers no gate for a collection the config does not name', function (): void {
    app(SitemapInclusionRules::class)->apply();

    expect(sitemapInclusionValue(sitemapInclusionEntry('people', 'person', ['editors_only' => true])))->toBeNull();
});

it('follows the configured mode for each collection', function (): void {
    // Swap the defaults: pages by route, tags by status
    config(['aether-seo.sitemap.inclusion' => ['pages' => 'route', 'post_tags' => 'status']]);
    app(SitemapInclusionRules::class)->apply();

    expect(sitemapInclusionValue(sitemapInclusionEntry('pages', 'private-page', ['editors_only' => true])))->toBeTrue()
        ->and(sitemapInclusionValue(sitemapInclusionEntry('post_tags', 'private-tag', ['editors_only' => true])))->toBeFalse();
});

it('replaces the configured gate with a registered rule', function (): void {
    // A rule that lists only entries flagged `listed`, ignoring the status fields
    $rules = app(SitemapInclusionRules::class);
    $rules->register('pages', static fn (StatamicEntry $entry, mixed $stored): bool => $entry->get('listed') === true);
    $rules->apply();

    expect(sitemapInclusionValue(sitemapInclusionEntry('pages', 'listed', ['listed' => true, 'editors_only' => true])))->toBeTrue()
        ->and(sitemapInclusionValue(sitemapInclusionEntry('pages', 'unlisted')))->toBeFalse()
        ->and($rules->all())->toHaveKey('pages');
});

it('registers a rule for a collection the config does not name', function (): void {
    $rules = app(SitemapInclusionRules::class);
    $rules->register('people', static fn (StatamicEntry $entry, mixed $stored): bool => $entry->get('profile') !== false);
    $rules->apply();

    expect(sitemapInclusionValue(sitemapInclusionEntry('people', 'with-profile')))->toBeTrue()
        ->and(sitemapInclusionValue(sitemapInclusionEntry('people', 'no-profile', ['profile' => false])))->toBeFalse();
});

it('applies a rule registered before the registry is applied, and only then', function (): void {
    // A fresh registry that has not applied yet, with a rule for a collection the config does not name
    $rules = new SitemapInclusionRules;
    $rules->register('people', static fn (StatamicEntry $entry, mixed $stored): bool => false);

    expect(sitemapInclusionValue(sitemapInclusionEntry('people', 'before-apply')))->toBeNull();

    // Apply, as the provider does once the application has booted
    $rules->apply();

    expect(sitemapInclusionValue(sitemapInclusionEntry('people', 'after-apply')))->toBeFalse();
});

it('keeps one registry for the application, so a provider and the add-on share it', function (): void {
    // Register through one resolution and read back through another
    app(SitemapInclusionRules::class)->register('people', static fn (StatamicEntry $entry, mixed $stored): bool => true);

    expect(app(SitemapInclusionRules::class)->all())->toHaveKey('people');
});

it('drops the cached callbacks under a Collection repository subclass', function (): void {
    // Swap in a subclass of the Stache repository, as the Eloquent driver does
    app()->singleton(CollectionRepository::class, static fn (): Statamic\Stache\Repositories\CollectionRepository => new class(app('stache')) extends Statamic\Stache\Repositories\CollectionRepository {});
    Collection::clearResolvedInstance(CollectionRepository::class);

    // Fill the cache, then register a rule that lists everything
    $rules = app(SitemapInclusionRules::class);
    $rules->apply();

    expect(sitemapInclusionValue(sitemapInclusionEntry('pages', 'subclass-early', ['editors_only' => true])))->toBeFalse();
    $rules->register('pages', static fn (StatamicEntry $entry, mixed $stored): bool => true);

    expect(sitemapInclusionValue(sitemapInclusionEntry('pages', 'subclass-late', ['editors_only' => true])))->toBeTrue();
});

it('applies a rule registered after the registry has been applied', function (): void {
    // Look the collection's computed callbacks up once, which caches them, then register
    $rules = app(SitemapInclusionRules::class);
    $rules->apply();

    expect(sitemapInclusionValue(sitemapInclusionEntry('pages', 'early', ['editors_only' => true])))->toBeFalse();

    $rules->register('pages', static fn (StatamicEntry $entry, mixed $stored): bool => true);

    // An entry made now reads the collection's callbacks afresh, so the cache must have been dropped
    expect(sitemapInclusionValue(sitemapInclusionEntry('pages', 'late', ['editors_only' => true])))->toBeTrue();
});

it('accepts a rule that takes the entry alone', function (): void {
    $rules = app(SitemapInclusionRules::class);
    $rules->register('pages', static fn (StatamicEntry $entry): bool => false);
    $rules->apply();

    expect(sitemapInclusionValue(sitemapInclusionEntry('pages', 'one-argument')))->toBeFalse();
});

it('names an unknown mode in a warning and registers no gate for it', function (): void {
    // Expect exactly one warning, naming the collection and the mode
    Log::shouldReceive('warning')->once()->withArgs(
        static fn (string $message, array $context): bool => str_contains($message, 'unknown sitemap inclusion mode')
            && $context['collection'] === 'people' && $context['mode'] === 'sometimes',
    );
    config(['aether-seo.sitemap.inclusion' => ['people' => 'sometimes', 'posts' => 'status']]);
    app(SitemapInclusionRules::class)->apply();

    expect(sitemapInclusionValue(sitemapInclusionEntry('people', 'unknown-mode', ['editors_only' => true])))->toBeNull()
        ->and(sitemapInclusionValue(sitemapInclusionEntry('posts', 'known-mode', ['editors_only' => true])))->toBeFalse();
});

it('registers no gate for an empty inclusion map, and logs nothing', function (): void {
    Log::shouldReceive('warning')->never();
    config(['aether-seo.sitemap.inclusion' => []]);
    app(SitemapInclusionRules::class)->apply();

    // `people` has no gate from the boot-time defaults, so any gate here came from this config
    expect(sitemapInclusionValue(sitemapInclusionEntry('people', 'no-config', ['editors_only' => true])))->toBeNull();
});

it('names an inclusion value that is not a map in a warning', function (mixed $inclusion, string $message): void {
    Log::shouldReceive('warning')->once()->withArgs(
        static fn (string $logged): bool => str_contains($logged, $message),
    );
    config(['aether-seo.sitemap.inclusion' => $inclusion]);
    app(SitemapInclusionRules::class)->apply();

    expect(sitemapInclusionValue(sitemapInclusionEntry('people', 'bad-config', ['editors_only' => true])))->toBeNull();
})->with([
    'a string' => ['status', 'is not a map of collection handles to modes'],
    'a list of handles' => [['people'], 'has no collection handle as its key'],
]);

it('applies the configured gates when the application boots', function (): void {
    // The provider applied the registry at boot, before this test's collections existed
    expect(sitemapInclusionValue(sitemapInclusionEntry('pages', 'booted', ['editors_only' => true])))->toBeFalse();
});
