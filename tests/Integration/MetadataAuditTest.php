<?php

declare(strict_types=1);

use Statamic\Entries\Collection as StatamicCollection;
use Statamic\Entries\Entry as StatamicEntry;
use Statamic\Facades\Collection;
use Statamic\Facades\Entry;
use Statamic\Facades\Site;
use UAMSWeb\Aether\Seo\Audit\AuditReport;
use UAMSWeb\Aether\Seo\Audit\Finding;
use UAMSWeb\Aether\Seo\Audit\MetadataAudit;

/**
 * `MetadataAudit` read directly: every field of each finding, the length bounds at
 * their edges, the texts it reads, the entries it skips, and the order it returns.
 */
beforeEach(function (): void {
    // Keep this test's collections and entries in a directory of its own
    $this->useTemporaryContent();

    // A routed collection, a second one, and one without a route
    foreach (['pages' => '/{slug}', 'news' => '/news/{slug}', 'snippets' => null] as $handle => $route) {
        $collection = Collection::make($handle);
        if ($route !== null) {
            $collection->routes($route);
        }

        $collection->save();
    }
});

/**
 * Save an entry for the audit to read.
 *
 * @param  string  $collection  The collection handle.
 * @param  string  $id  The entry id, also its slug.
 * @param  array<string, mixed>  $data  The entry's values.
 * @param  string  $site  The site handle.
 * @return StatamicEntry The saved entry.
 */
function metadataAuditEntry(string $collection, string $id, array $data, string $site = 'default'): StatamicEntry
{
    // Make and save the entry
    $entry = Entry::make();
    if (! $entry instanceof StatamicEntry) {
        throw new RuntimeException('The entry was not made.');
    }

    $entry->id($id);
    $entry->collection($collection);
    $entry->locale($site);
    $entry->slug($id);
    $entry->data($data);
    $entry->published(true);
    $entry->save();

    return $entry;
}

/**
 * A description of exactly the given length, made distinct by its start.
 *
 * @param  string  $start  What makes it unique.
 * @param  int  $length  Its length in characters.
 * @return string The description.
 */
function metadataAuditText(string $start, int $length): string
{
    return str_pad($start, $length, '.');
}

/**
 * A report's findings as arrays, in the order the audit returned them.
 *
 * @param  AuditReport  $report  The report.
 * @return list<array<string, string>> The findings.
 */
function metadataAuditRows(AuditReport $report): array
{
    return array_map(static fn (Finding $finding): array => $finding->toArray(), $report->findings);
}

/**
 * One expected finding row about a page in the default site.
 *
 * @param  string  $type  The finding type.
 * @param  string  $id  The entry id, also its slug.
 * @param  string  $value  The text it is about.
 * @param  string  $detail  What is wrong.
 * @return array<string, string> The row.
 */
function metadataAuditPage(string $type, string $id, string $value, string $detail): array
{
    return ['type' => $type, 'site' => 'default', 'collection' => 'pages', 'id' => $id, 'url' => '/'.$id, 'value' => $value, 'detail' => $detail];
}

it('reports each finding with every field, measuring lengths against the bounds', function (): void {
    // Save a page for each finding, and pages that sit exactly on each bound
    metadataAuditEntry('pages', 'blank', ['title' => 'A page with no description']);
    metadataAuditEntry('pages', 'spaces', ['title' => '   ', 'excerpt' => metadataAuditText('A page titled with spaces only', 80)]);
    metadataAuditEntry('pages', 'brand', ['title' => 'uams', 'excerpt' => '  Just another UAMSHealth site ']);
    metadataAuditEntry('pages', 'short', ['title' => 'Short one', 'excerpt' => 'Caf&eacute; &quot;quoted&quot; &amp; <b>bold</b>  text']);
    metadataAuditEntry('pages', 'long', ['title' => metadataAuditText('A long title', 71), 'excerpt' => metadataAuditText('A long description', 161)]);
    metadataAuditEntry('pages', 'least', ['title' => 'Ten chars!', 'excerpt' => metadataAuditText('The shortest description', 50)]);
    metadataAuditEntry('pages', 'most', ['title' => metadataAuditText('The longest title', 70), 'excerpt' => metadataAuditText('The longest description', 160)]);
    metadataAuditEntry('pages', 'number', ['title' => 'A numbered page', 'excerpt' => 12345]);

    // Run the audit over the pages
    $report = (new MetadataAudit)->run(['pages'], []);

    // Expect every field of each finding, and nothing for the pages on a bound
    expect($report->scanned)->toBe(8)
        ->and(metadataAuditRows($report))->toBe([
            metadataAuditPage(Finding::MISSING_DESCRIPTION, 'blank', '', 'no description'),
            metadataAuditPage(Finding::PLACEHOLDER_DESCRIPTION, 'brand', 'Just another UAMSHealth site', 'a placeholder description'),
            metadataAuditPage(Finding::PLACEHOLDER_TITLE, 'brand', 'uams', 'a placeholder title'),
            metadataAuditPage(Finding::DESCRIPTION_TOO_LONG, 'long', metadataAuditText('A long description', 161), '161 characters, over 160'),
            metadataAuditPage(Finding::TITLE_TOO_LONG, 'long', metadataAuditText('A long title', 71), '71 characters, over 70'),
            metadataAuditPage(Finding::DESCRIPTION_TOO_SHORT, 'number', '12345', '5 characters, under 50'),
            metadataAuditPage(Finding::DESCRIPTION_TOO_SHORT, 'short', 'Café "quoted" & bold text', '25 characters, under 50'),
            metadataAuditPage(Finding::TITLE_TOO_SHORT, 'short', 'Short one', '9 characters, under 10'),
            metadataAuditPage(Finding::MISSING_TITLE, 'spaces', '', 'no title'),
        ]);
});

it('reads the computed title before the stored one, skipping an empty, false or empty list value', function (): void {
    // Save a page titled only by its computed title, and pages whose computed title is empty in each way
    metadataAuditEntry('pages', 'composed', ['document_title' => 'A composed document title', 'excerpt' => metadataAuditText('A composed page', 80)]);
    metadataAuditEntry('pages', 'false', ['document_title' => false, 'excerpt' => metadataAuditText('A false title', 80)]);
    metadataAuditEntry('pages', 'list', ['document_title' => [], 'excerpt' => metadataAuditText('An empty list title', 80)]);

    // Run the audit over the pages
    $report = (new MetadataAudit)->run(['pages'], []);

    // Expect the composed title to count, and the others to be missing
    expect(metadataAuditRows($report))->toBe([
        metadataAuditPage(Finding::MISSING_TITLE, 'false', '', 'no title'),
        metadataAuditPage(Finding::MISSING_TITLE, 'list', '', 'no title'),
    ]);
});

it('reports a noindex page for each value that turns the field on', function (mixed $value, bool $noindex): void {
    // Save a page with the noindex field set to the value
    metadataAuditEntry('pages', 'page', ['title' => 'A page with a title', 'excerpt' => metadataAuditText('A page', 80), 'robots_index_meta' => $value]);

    // Run the audit over the pages
    $report = (new MetadataAudit)->run(['pages'], []);

    // Expect a noindex finding, with no text, only for a value that turns it on
    expect(metadataAuditRows($report))->toBe($noindex ? [metadataAuditPage(Finding::NOINDEX, 'page', '', 'asks search engines not to index the page')] : []);
})->with([
    'true' => [true, true],
    'one' => [1, true],
    'string one' => ['1', true],
    'string true' => ['true', true],
    'zero' => [0, false],
    'two' => [2, false],
    'false' => [false, false],
]);

it('skips the noindex check when the configured field is not a field handle', function (mixed $field): void {
    // Save a page with the default noindex field on, then configure a field that is not a handle
    metadataAuditEntry('pages', 'page', ['title' => 'A page with a title', 'excerpt' => metadataAuditText('A page', 80), 'robots_index_meta' => true]);
    config(['aether-seo.audit.noindex_field' => $field]);

    // Run the audit over the pages
    $report = (new MetadataAudit)->run(['pages'], []);

    // Expect no finding and no error
    expect(metadataAuditRows($report))->toBe([]);
})->with([
    'null' => [null],
    'a list' => [['robots_index_meta']],
]);

it('reports duplicates after a text that only one page carries', function (): void {
    // Save a page with a text of its own first, then two that share theirs
    metadataAuditEntry('pages', 'a-alone', ['title' => 'A page of its own', 'excerpt' => metadataAuditText('A page of its own', 80)]);
    metadataAuditEntry('pages', 'b-twin', ['title' => 'A twin page title', 'excerpt' => metadataAuditText('A twin page', 80)]);
    metadataAuditEntry('pages', 'c-twin', ['title' => 'Another twin title', 'excerpt' => metadataAuditText('A twin page', 80)]);

    // Run the audit over the pages
    $report = (new MetadataAudit)->run(['pages'], []);

    // Expect both twins reported, each naming the other
    expect(metadataAuditRows($report))->toBe([
        metadataAuditPage(Finding::DUPLICATE_DESCRIPTION, 'b-twin', metadataAuditText('A twin page', 80), 'same description as /c-twin'),
        metadataAuditPage(Finding::DUPLICATE_DESCRIPTION, 'c-twin', metadataAuditText('A twin page', 80), 'same description as /b-twin'),
    ]);
});

it('reads no entry in a collection without a route', function (): void {
    // Save an entry with findings in the collection that has no route
    metadataAuditEntry('snippets', 'snippet', ['title' => 'uams']);

    // Run the audit over that collection
    $report = (new MetadataAudit)->run(['snippets'], []);

    // Expect nothing read and nothing found
    expect($report->scanned)->toBe(0)
        ->and($report->findings)->toBe([]);
});

it('sorts findings by site, collection, URL and type', function (): void {
    // Add a second site, and let both collections publish in each
    config(['statamic.system.multisite' => true]);
    Site::setSites([
        'default' => ['name' => 'Main', 'url' => '/', 'locale' => 'en_US'],
        'second' => ['name' => 'Second', 'url' => '/second/', 'locale' => 'en_US'],
    ]);
    foreach (['pages', 'news'] as $handle) {
        $collection = Collection::findByHandle($handle);
        if (! $collection instanceof StatamicCollection) {
            throw new RuntimeException('A collection is missing.');
        }

        $collection->sites(['default', 'second']);
        $collection->save();
    }

    // Save findings whose order differs under each sort key: noindex before a duplicate, and pages before news
    $twin = metadataAuditText('A twin page', 80);
    metadataAuditEntry('pages', 'zebra', ['title' => 'The zebra page', 'excerpt' => $twin, 'robots_index_meta' => true], 'second');
    metadataAuditEntry('pages', 'yak', ['title' => 'The yak page', 'excerpt' => $twin], 'second');
    metadataAuditEntry('news', 'ant', ['title' => 'The ant story']);
    metadataAuditEntry('pages', 'bee', ['title' => 'The bee page']);

    // Run the audit over both collections and sites
    $report = (new MetadataAudit)->run(['pages', 'news'], []);

    // Expect the default site first, news before pages, then URL, then type order
    $rows = array_map(static fn (array $row): string => implode(' ', [$row['site'], $row['collection'], $row['url'], $row['type']]), metadataAuditRows($report));
    expect($rows)->toBe([
        'default news /news/ant missing_description',
        'default pages /bee missing_description',
        'second pages /second/yak duplicate_description',
        'second pages /second/zebra duplicate_description',
        'second pages /second/zebra noindex',
    ]);
});

it('reads a description that is not valid UTF-8 as missing', function (): void {
    // Save a page, then give its excerpt a byte sequence that is not UTF-8, quietly so no search job encodes it
    $entry = metadataAuditEntry('pages', 'broken', ['title' => 'A page with broken text']);
    $entry->set('excerpt', "Caf\xC3\x28 hours");
    $entry->saveQuietly();

    // Run the audit over the pages
    $report = (new MetadataAudit)->run(['pages'], []);

    // Expect the description reported missing rather than the audit failing
    expect(metadataAuditRows($report))->toBe([metadataAuditPage(Finding::MISSING_DESCRIPTION, 'broken', '', 'no description')]);
});
