<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Statamic\Entries\Collection as StatamicCollection;
use Statamic\Entries\Entry as StatamicEntry;
use Statamic\Events\EntrySaving;
use Statamic\Facades\Collection;
use Statamic\Facades\Entry;
use Statamic\Facades\Site;
use UAMSWeb\Aether\Seo\Titles\DocumentTitles;

/**
 * `seo:audit`: findings per entry, the summary before them, the three formats,
 * the options and the exit status, and a run that saves nothing and makes no request.
 */
beforeEach(function (): void {
    // Keep this test's collections and entries in a directory of its own
    $this->contentRoot = $this->useTemporaryContent();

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
 * A description long enough to pass the default bounds, made distinct by its tail.
 *
 * @param  string  $tail  What makes it unique.
 * @return string The description.
 */
function auditDescription(string $tail): string
{
    return 'A description long enough to sit inside the default bounds, about '.$tail.'.';
}

/**
 * Save an entry with the given data.
 *
 * @param  string  $collection  The collection handle.
 * @param  string  $id  The entry id, also its slug.
 * @param  array<string, mixed>  $data  The entry's values.
 * @param  bool  $published  Whether it is published.
 * @return StatamicEntry The saved entry.
 */
function auditEntry(string $collection, string $id, array $data, bool $published = true): StatamicEntry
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
    $entry->published($published);
    $entry->save();

    return $entry;
}

/**
 * Run the command and return its exit status and output.
 *
 * @param  array<string, mixed>  $options  The command's options.
 * @return array{0: int, 1: string} The exit status and everything it printed.
 */
function auditRun(array $options = []): array
{
    $status = Artisan::call('seo:audit', $options);

    return [$status, Artisan::output()];
}

/**
 * The findings in a run's JSON output, as `type id` pairs.
 *
 * @param  string  $output  The JSON the command printed.
 * @return array<string, mixed> The decoded report.
 */
function auditJson(string $output): array
{
    /** @var array<string, mixed> $report */
    $report = json_decode($output, true, flags: JSON_THROW_ON_ERROR);

    return $report;
}

/**
 * The findings in a run's JSON output.
 *
 * @param  string  $output  The JSON the command printed.
 * @return list<array<string, mixed>> The finding rows.
 */
function auditFindings(string $output): array
{
    /** @var list<array<string, mixed>> $findings */
    $findings = auditJson($output)['findings'] ?? [];

    return $findings;
}

/**
 * One column of the finding about the given entry.
 *
 * @param  list<array<string, mixed>>  $findings  The finding rows.
 * @param  string  $id  The entry id.
 * @param  string  $column  The column.
 * @return mixed The value, or null when no finding names the entry.
 */
function auditField(array $findings, string $id, string $column): mixed
{
    foreach ($findings as $finding) {
        if (($finding['id'] ?? null) === $id) {
            return $finding[$column] ?? null;
        }
    }

    return null;
}

/**
 * The `type id` pairs a list of finding rows names, sorted.
 *
 * @param  iterable<mixed>  $rows  Finding rows keyed by column.
 * @return list<string> The pairs.
 */
function auditPairs(iterable $rows): array
{
    $pairs = [];
    foreach ($rows as $row) {
        if (is_array($row) && is_string($row['type'] ?? null) && is_string($row['id'] ?? null)) {
            $pairs[] = $row['type'].' '.$row['id'];
        }
    }

    sort($pairs);

    return $pairs;
}

it('reports a missing description and a placeholder one as separate findings', function (): void {
    // Save a page with no description, one with a placeholder, and a clean one
    auditEntry('pages', 'blank', ['title' => 'A page with no description']);
    auditEntry('pages', 'placeholder', ['title' => 'A page with a placeholder', 'excerpt' => '  Just another <b>UAMSHealth</b> site ']);
    auditEntry('pages', 'clean', ['title' => 'A page that is fine', 'excerpt' => auditDescription('a clean page')]);

    // Run the audit as JSON
    [$status, $output] = auditRun(['--collection' => ['pages'], '--format' => 'json']);

    // Expect one finding each, of different types, and nothing on the clean page
    expect($status)->toBe(1)
        ->and(auditPairs(auditFindings($output)))->toBe(['missing_description blank', 'placeholder_description placeholder']);
});

it('reports every entry that shares a description or title within a site, once each', function (): void {
    // Save two pages with the same description and title, differing only in case and spacing, and a third that differs
    auditEntry('pages', 'first', ['title' => 'Cardiology Clinic', 'excerpt' => auditDescription('the heart')]);
    auditEntry('pages', 'second', ['title' => 'cardiology  clinic', 'excerpt' => '  '.strtoupper(auditDescription('the heart'))]);
    auditEntry('pages', 'third', ['title' => 'Dermatology Clinic', 'excerpt' => auditDescription('the skin')]);

    // Run the audit
    [$status, $output] = auditRun(['--collection' => ['pages'], '--format' => 'json']);
    $findings = auditFindings($output);

    // Expect each of the pair reported once per text, naming the other's URL
    expect($status)->toBe(1)
        ->and(auditPairs($findings))->toBe(['duplicate_description first', 'duplicate_description second', 'duplicate_title first', 'duplicate_title second'])
        ->and(auditField($findings, 'first', 'detail'))->toBe('same description as /second');
});

it('compares duplicates within a site only', function (): void {
    // Add a second site and save the same description in each
    config(['statamic.system.multisite' => true]);
    Site::setSites([
        'default' => ['name' => 'Main', 'url' => '/', 'locale' => 'en_US'],
        'second' => ['name' => 'Second', 'url' => '/second/', 'locale' => 'en_US'],
    ]);
    $pages = Collection::findByHandle('pages');
    if (! $pages instanceof StatamicCollection) {
        throw new RuntimeException('The pages collection is missing.');
    }

    $pages->sites(['default', 'second']);
    $pages->save();
    auditEntry('pages', 'main', ['title' => 'Main page title', 'excerpt' => auditDescription('both sites')]);
    $other = auditEntry('pages', 'other', ['title' => 'Other page title', 'excerpt' => auditDescription('both sites')]);
    $other->locale('second');
    $other->save();

    // Run the audit across both sites, then the second only
    [$status, $output] = auditRun(['--collection' => ['pages'], '--format' => 'json']);
    [, $secondOnly] = auditRun(['--collection' => ['pages'], '--site' => ['second'], '--format' => 'json']);

    // Expect no duplicate across sites, and the site option to narrow what is read
    expect($status)->toBe(0)
        ->and(auditJson($output)['scanned'])->toBe(2)
        ->and(auditJson($secondOnly)['scanned'])->toBe(1);
});

it('prints the number of entries scanned before any finding', function (): void {
    // Save two pages, one with a finding
    auditEntry('pages', 'blank', ['title' => 'A page with no description']);
    auditEntry('pages', 'clean', ['title' => 'A page that is fine', 'excerpt' => auditDescription('a clean page')]);

    // Run the audit as a table
    [$status, $output] = auditRun(['--collection' => ['pages']]);

    // Expect the summary line, with every type's count, before the finding row
    $summary = strpos($output, 'Scanned 2 entries in pages; 1 findings.');
    expect($status)->toBe(1)
        ->and($summary)->toBe(0)
        ->and($output)->toContain('  missing_description: 1')->toContain('  noindex: 0')
        ->and(strpos($output, 'missing_description: 1'))->toBeLessThan((int) strpos($output, '| missing_description |'));
});

it('prints the same findings as a table, as JSON and as CSV', function (): void {
    // Save pages with several kinds of finding
    auditEntry('pages', 'blank', ['title' => 'A page with no description']);
    auditEntry('pages', 'short', ['title' => 'Short', 'excerpt' => 'Too short to be useful.']);
    auditEntry('pages', 'long', ['title' => 'A page with too much', 'excerpt' => str_repeat('A very long description. ', 10), 'robots_index_meta' => true]);
    auditEntry('pages', 'comma', ['title' => 'A "quoted", comma title', 'excerpt' => auditDescription('quotes, "commas" and more')]);

    // Run the audit in each format
    [, $table] = auditRun(['--collection' => ['pages']]);
    [, $json] = auditRun(['--collection' => ['pages'], '--format' => 'json']);
    [$status, $csv] = auditRun(['--collection' => ['pages'], '--format' => 'csv']);

    // Read the rows back from the CSV, after the summary lines
    $lines = preg_split('/\R/', trim($csv)) ?: [];
    $header = array_search('type,site,collection,id,url,value,detail', $lines, true);
    $rows = [];
    foreach (array_slice($lines, (int) $header + 1) as $line) {
        $rows[] = array_combine(['type', 'site', 'collection', 'id', 'url', 'value', 'detail'], str_getcsv($line, escape: ''));
    }

    // Read the type and id columns back from the table
    $tableRows = [];
    foreach (preg_split('/\R/', $table) ?: [] as $line) {
        $cells = array_map(trim(...), explode('|', $line));
        if (count($cells) === 9 && in_array($cells[1], ['missing_description', 'description_too_short', 'description_too_long', 'title_too_short', 'noindex'], true)) {
            $tableRows[] = ['type' => $cells[1], 'id' => $cells[4]];
        }
    }

    // Expect one set of findings across all three, with the CSV values intact
    $expected = ['description_too_long long', 'description_too_short short', 'missing_description blank', 'noindex long', 'title_too_short short'];
    expect(auditPairs(auditFindings($json)))->toBe($expected)
        ->and(auditPairs($rows))->toBe($expected)
        ->and(auditPairs($tableRows))->toBe($expected)
        ->and($header)->toBeInt()
        ->and($status)->toBe(1)
        ->and(auditField($rows, 'short', 'value'))->toBe('Too short to be useful.');
});

it('reads only published entries with a URL in the chosen collections', function (): void {
    // Save findings in a draft, in a collection with no route, and in a second collection
    auditEntry('pages', 'draft', ['title' => 'A draft'], published: false);
    auditEntry('snippets', 'snippet', ['title' => 'A snippet']);
    auditEntry('news', 'story', ['title' => 'A story without a description']);
    auditEntry('pages', 'page', ['title' => 'A page without a description']);

    // Run the audit with the default collections, with one named, and with the config's list
    [, $default] = auditRun(['--format' => 'json']);
    [, $named] = auditRun(['--collection' => ['news'], '--format' => 'json']);
    config(['aether-seo.audit.collections' => ['pages']]);
    [, $configured] = auditRun(['--format' => 'json']);

    // Expect every routed collection by default, then only the one chosen
    expect(auditJson($default)['collections'])->toBe(['pages', 'news'])
        ->and(auditJson($default)['scanned'])->toBe(2)
        ->and(auditJson($named)['collections'])->toBe(['news'])
        ->and(auditPairs(auditFindings($named)))->toBe(['missing_description story'])
        ->and(auditJson($configured)['collections'])->toBe(['pages']);
});

it('reports a missing or placeholder title, and checks the title the partial renders', function (): void {
    // Register a formula for news, and save a page with no title, one with a placeholder, and a story
    app(DocumentTitles::class)->register('news', static fn (StatamicEntry $entry): string => (is_string($entry->get('title')) ? $entry->get('title') : '').' | Newsroom | UAMS');
    auditEntry('pages', 'untitled', ['title' => '', 'excerpt' => auditDescription('no title')]);
    auditEntry('pages', 'brand', ['title' => 'uams', 'excerpt' => auditDescription('a brand title')]);
    auditEntry('news', 'story', ['title' => 'A story whose composed title runs well past the maximum length', 'excerpt' => auditDescription('a story')]);

    // Run the audit
    [, $output] = auditRun(['--format' => 'json']);
    $findings = auditFindings($output);

    // Expect each title finding, the long one measured on the composed title
    expect(auditPairs($findings))->toBe(['missing_title untitled', 'placeholder_title brand', 'title_too_long story'])
        ->and(auditField($findings, 'story', 'value'))->toBe('A story whose composed title runs well past the maximum length | Newsroom | UAMS');
});

it('takes its placeholders, bounds and noindex field from the config', function (): void {
    // Save one page, then change what counts as a finding
    auditEntry('pages', 'page', ['title' => 'Tiny', 'excerpt' => 'Our clinic', 'hidden' => '1', 'robots_index_meta' => true]);
    config([
        'aether-seo.audit.placeholders' => ['our clinic'],
        'aether-seo.audit.title_length' => ['min' => null, 'max' => null],
        'aether-seo.audit.noindex_field' => 'hidden',
    ]);

    // Run the audit
    [, $output] = auditRun(['--format' => 'json']);

    // Expect the configured placeholder and field, and no title bound
    expect(auditPairs(auditFindings($output)))->toBe(['noindex page', 'placeholder_description page']);
});

it('exits 0 with no findings, and still prints the summary', function (): void {
    // Save a clean page
    auditEntry('pages', 'clean', ['title' => 'A page that is fine', 'excerpt' => auditDescription('a clean page')]);

    // Run the audit
    [$status, $output] = auditRun(['--collection' => ['pages']]);

    // Expect success and the summary
    expect($status)->toBe(0)
        ->and($output)->toContain('Scanned 1 entries in pages; 0 findings.')
        ->and($output)->not->toContain('| Type');
});

it('exits 2 without reading content when an option names nothing', function (array $options, string $message): void {
    // Save a page with a finding
    auditEntry('pages', 'blank', ['title' => 'A page with no description']);

    // Run the audit with the bad option
    /** @var array<string, mixed> $options */
    [$status, $output] = auditRun($options);

    // Expect the could-not-run status and the reason, with no summary
    expect($status)->toBe(2)
        ->and($output)->toContain($message)
        ->and($output)->not->toContain('Scanned');
})->with([
    'unknown collection' => [['--collection' => ['nope']], 'Unknown collection [nope].'],
    'unknown site' => [['--site' => ['nope']], 'Unknown site [nope].'],
    'unknown format' => [['--format' => 'xml'], 'Unknown --format'],
]);

it('exits 2 when no collection has a route and none is named', function (): void {
    // Run the audit after removing every collection with a route
    Collection::findByHandle('pages')?->delete();
    Collection::findByHandle('news')?->delete();
    [$status, $output] = auditRun();

    // Expect the could-not-run status
    expect($status)->toBe(2)->and($output)->toContain('No collection to audit');
});

it('changes no entry and makes no request', function (): void {
    // Save pages with findings and record the content on disk
    auditEntry('pages', 'blank', ['title' => 'A page with no description']);
    auditEntry('pages', 'second', ['title' => 'Same title', 'excerpt' => auditDescription('twins')]);
    auditEntry('pages', 'third', ['title' => 'Same title', 'excerpt' => auditDescription('twins')]);
    $root = $this->contentRoot;
    $snapshot = static fn (): array => collect(File::allFiles($root))
        ->mapWithKeys(static fn (SplFileInfo $file): array => [$file->getPathname() => hash_file('sha256', $file->getPathname())])
        ->sortKeys()->all();
    $before = $snapshot();

    // Fail on any HTTP request or entry save during the run
    Http::preventStrayRequests();
    $saves = 0;
    Event::listen(EntrySaving::class, static function () use (&$saves): void {
        $saves++;
    });

    // Run the audit in every format
    foreach (['table', 'json', 'csv'] as $format) {
        auditRun(['--format' => $format]);
    }

    // Expect the same files with the same contents, and no save
    expect($before)->not->toBeEmpty()
        ->and($snapshot())->toBe($before)
        ->and($saves)->toBe(0);
});

it('prints the summary, then the findings, exactly, in each format', function (string $format): void {
    // Save one page whose description is too short and carries a character outside ASCII
    auditEntry('pages', 'cafe', ['title' => 'The café page title', 'excerpt' => 'Café hours']);

    // Run the audit in the format
    [$status, $output] = auditRun(['--collection' => ['pages'], '--format' => $format]);

    // Expect the whole output, character for character
    $fixture = __DIR__.'/../Fixtures/AuditOutput/'.$format.'.txt';
    expect($status)->toBe(1)
        ->and(str_replace("\r\n", "\n", $output))->toBe(str_replace("\r\n", "\n", (string) file_get_contents($fixture)));
})->with(['table', 'json', 'csv']);

it('reads each chosen collection and site once, in the order first named', function (): void {
    // Add a second site, and save a page in each
    config(['statamic.system.multisite' => true]);
    Site::setSites([
        'default' => ['name' => 'Main', 'url' => '/', 'locale' => 'en_US'],
        'second' => ['name' => 'Second', 'url' => '/second/', 'locale' => 'en_US'],
    ]);
    auditEntry('pages', 'page', ['title' => 'A page that is fine', 'excerpt' => auditDescription('a page')]);

    // Run the audit naming a collection and a site twice, with another between
    [, $output] = auditRun([
        '--collection' => ['pages', 'pages', 'news'],
        '--site' => ['default', 'default', 'second'],
        '--format' => 'json',
    ]);

    // Expect each named once, as lists
    $report = auditJson($output);
    expect($report['collections'])->toBe(['pages', 'news'])
        ->and($report['sites'])->toBe(['default', 'second'])
        ->and($output)->toContain("\"collections\": [\n        \"pages\",\n        \"news\"\n    ],")
        ->and($output)->toContain("\"sites\": [\n        \"default\",\n        \"second\"\n    ],");
});

it('reads the configured collections, trimmed, and skips any that is not a handle', function (): void {
    // Configure a padded handle, blank strings and a number
    config(['aether-seo.audit.collections' => [' news ', '', '   ', 5]]);

    // Run the audit
    [$status, $output] = auditRun(['--format' => 'json']);

    // Expect only the trimmed handle
    expect($status)->toBe(0)
        ->and(auditJson($output)['collections'])->toBe(['news']);
});
