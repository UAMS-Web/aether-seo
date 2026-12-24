<?php

declare(strict_types=1);

use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Statamic\Contracts\Entries\QueryBuilder;
use Statamic\Entries\Entry as StatamicEntry;
use Statamic\Facades\Collection;
use Statamic\Facades\Entry;
use Statamic\Query\Builder;
use UAMSWeb\Aether\Seo\Audit\Finding;
use UAMSWeb\Aether\Seo\Audit\MetadataAudit;
use UAMSWeb\Aether\Seo\Entries\EntryQuery;
use UAMSWeb\Aether\Seo\Entries\UnreadableEntries;
use UAMSWeb\Aether\Seo\Tests\Fixtures\Entries\IndexedEntryQueryBuilder;
use UAMSWeb\Aether\Seo\Tests\Fixtures\Entries\OpaqueEntryQueryBuilder;
use UAMSWeb\Aether\Seo\Titles\TitleOrdinals;

/**
 * The entry queries the audit and title ordinals run, on each kind of entries driver:
 * the Stache, a builder on Statamic's Eloquent base as `statamic/eloquent-driver`
 * hands back, and a builder on neither base, which they cannot call.
 *
 * @command  vendor/bin/pest tests/Integration/EntryDriversTest.php
 */
beforeEach(function (): void {
    // Keep this test's collections and entries in a directory of its own
    $this->useTemporaryContent();

    // Two routed collections
    foreach (['pages', 'news'] as $handle) {
        $collection = Collection::make($handle);
        $collection->routes('/'.$handle.'/{slug}');
        $collection->save();
    }
});

/**
 * Save a published entry.
 *
 * @param  string  $collection  The collection handle.
 * @param  string  $id  The entry id, also its slug.
 * @param  array<string, mixed>  $data  The entry's values.
 * @return StatamicEntry The saved entry.
 */
function entryDriversEntry(string $collection, string $id, array $data): StatamicEntry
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
    $entry->published(true);
    $entry->save();

    return $entry;
}

/**
 * Make `Entry::query()` hand back a builder on neither of Statamic's query bases.
 */
function entryDriversUseOpaqueBuilder(): void
{
    app()->bind(QueryBuilder::class, static fn (): OpaqueEntryQueryBuilder => new OpaqueEntryQueryBuilder);
}

/**
 * The composed title the ordinals give an entry whose stored title is its composed one.
 *
 * @param  StatamicEntry  $entry  The entry.
 * @return string The title, with any ordinal.
 */
function entryDriversTitle(StatamicEntry $entry): string
{
    // Compose every entry's title as its trimmed stored title
    $compose = static function (StatamicEntry $peer): string {
        $title = $peer->get('title');

        return is_scalar($title) ? trim((string) $title) : '';
    };

    return app(TitleOrdinals::class)->unique($entry, $compose($entry), $compose);
}

it('hands back the builder of either query base, and refuses another', function (): void {
    // The Stache builder, then the Eloquent-based one
    $stache = EntryQuery::make();
    IndexedEntryQueryBuilder::install();
    $eloquent = EntryQuery::make();

    // Then a builder on neither base, which is refused by name
    entryDriversUseOpaqueBuilder();

    expect($stache)->toBeInstanceOf(Builder::class)
        ->and($eloquent)->toBeInstanceOf(IndexedEntryQueryBuilder::class)
        ->and(static fn (): mixed => EntryQuery::make())->toThrow(UnreadableEntries::class, '['.OpaqueEntryQueryBuilder::class.']');
});

it('audits the entries an Eloquent-based builder finds', function (): void {
    // A page with no description, one with a description, and one in a collection not audited
    entryDriversEntry('pages', 'bare', ['title' => 'Bare page']);
    entryDriversEntry('pages', 'described', ['title' => 'Described page', 'excerpt' => str_pad('A described page', 120, '.')]);
    entryDriversEntry('news', 'story', ['title' => 'A story']);
    IndexedEntryQueryBuilder::install();

    // Expect the two pages read, and the bare one reported
    $report = app(MetadataAudit::class)->run(['pages'], []);
    $missing = array_values(array_filter($report->findings, static fn (Finding $finding): bool => $finding->type === 'missing_description'));

    expect($report->scanned)->toBe(2)
        ->and(array_map(static fn (Finding $finding): string => $finding->id, $missing))->toBe(['bare']);
});

it('refuses to audit through a builder on neither query base', function (): void {
    // A page the audit would report, behind a builder it cannot call
    entryDriversEntry('pages', 'bare', ['title' => 'Bare page']);
    entryDriversUseOpaqueBuilder();

    // Expect an exception naming the builder
    expect(static fn (): mixed => app(MetadataAudit::class)->run(['pages'], []))
        ->toThrow(UnreadableEntries::class, 'Cannot read entries through ['.OpaqueEntryQueryBuilder::class.']');
});

it('exits 2 from seo:audit naming a builder on neither query base', function (): void {
    // A page the audit would report, behind a builder it cannot call
    entryDriversEntry('pages', 'bare', ['title' => 'Bare page']);
    entryDriversUseOpaqueBuilder();

    // Expect the command to fail and name the builder, reporting no scan
    $status = Artisan::call('seo:audit', ['--collection' => ['pages']]);
    $output = Artisan::output();

    expect($status)->toBe(2)
        ->and($output)->toContain(OpaqueEntryQueryBuilder::class)
        ->and($output)->not->toContain('Scanned');
});

it('numbers colliding titles through an Eloquent-based builder', function (): void {
    // Two entries with one title, one padded and cased differently, one unique, and one in another collection
    $first = entryDriversEntry('pages', 'id-a', ['title' => 'Jane Doe']);
    $padded = entryDriversEntry('pages', 'id-b', ['title' => '  Jane Doe  ']);
    $cased = entryDriversEntry('pages', 'id-c', ['title' => 'JANE DOE']);
    entryDriversEntry('news', 'id-d', ['title' => 'Jane Doe']);
    IndexedEntryQueryBuilder::install();

    // Expect the padded one numbered, and the differently cased one left alone
    expect(entryDriversTitle($first))->toBe('Jane Doe')
        ->and(entryDriversTitle($padded))->toBe('Jane Doe (2)')
        ->and(entryDriversTitle($cased))->toBe('JANE DOE');
});

it('numbers colliding titles holding like wildcards and a backslash, on either builder', function (string $title, bool $indexed): void {
    // Two entries with one title, and one that differs only where a wildcard stands
    entryDriversEntry('pages', 'id-a', ['title' => $title]);
    $second = entryDriversEntry('pages', 'id-b', ['title' => $title]);
    $near = entryDriversEntry('pages', 'id-c', ['title' => strtr($title, ['%' => 'x', '_' => 'y', '\\' => 'z'])]);
    if ($indexed) {
        IndexedEntryQueryBuilder::install();
    }

    // Expect the second entry numbered, and the near one left alone
    expect(entryDriversTitle($second))->toBe($title.' (2)')
        ->and(entryDriversTitle($near))->toBe(strtr($title, ['%' => 'x', '_' => 'y', '\\' => 'z']));
})->with([
    'Stache, a percent sign and an underscore' => ['50% off_now', false],
    'Stache, an escaped underscore' => ['A\\_B', false],
    'Eloquent, a percent sign and an underscore' => ['50% off_now', true],
    'Eloquent, an escaped underscore' => ['A\\_B', true],
]);

it('numbers colliding titles with non-ASCII capitals, on either builder', function (bool $indexed): void {
    // Two entries with one title whose first letter only a full Unicode lowercasing folds
    entryDriversEntry('pages', 'id-a', ['title' => 'Élan Awards']);
    $second = entryDriversEntry('pages', 'id-b', ['title' => 'Élan Awards']);
    if ($indexed) {
        IndexedEntryQueryBuilder::install();
    }

    // Expect the second entry numbered
    expect(entryDriversTitle($second))->toBe('Élan Awards (2)');
})->with([
    'Stache' => [false],
    'Eloquent' => [true],
]);

it('sends the database a like pattern with no backslash and no non-ASCII text', function (): void {
    // An entry whose title holds a backslash and an accented capital
    $entry = entryDriversEntry('pages', 'id-a', ['title' => 'A\\_B Élan']);
    IndexedEntryQueryBuilder::install();

    // Record the values bound to each query
    $bindings = [];
    DB::connection('aether_seo_indexed_entries')->listen(static function (QueryExecuted $query) use (&$bindings): void {
        $bindings = [...$bindings, ...$query->bindings];
    });
    entryDriversTitle($entry);

    // Expect the backslash as a wildcard, the accented run widened, and the whole lowercased
    expect($bindings)->toBe(['pages', '%a__b %lan%']);
});

it('leaves the plain title when the builder is on neither query base', function (): void {
    // Two entries with one title, behind a builder the ordinals cannot call
    entryDriversEntry('pages', 'id-a', ['title' => 'Jane Doe']);
    $second = entryDriversEntry('pages', 'id-b', ['title' => 'Jane Doe']);
    entryDriversUseOpaqueBuilder();

    // Expect no ordinal
    expect(entryDriversTitle($second))->toBe('Jane Doe');
});
