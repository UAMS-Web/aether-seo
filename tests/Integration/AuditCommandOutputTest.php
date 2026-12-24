<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Artisan;
use Statamic\Entries\Entry as StatamicEntry;
use Statamic\Facades\Collection;
use Statamic\Facades\Entry;
use Statamic\Facades\Site;

/**
 * `seo:audit`: the exact output of each format, and how it reads the collections
 * and sites it is given or configured with.
 */
beforeEach(function (): void {
    // Keep this test's collections and entries in a directory of its own
    $this->useTemporaryContent();

    // Two routed collections
    foreach (['pages' => '/{slug}', 'news' => '/news/{slug}'] as $handle => $route) {
        $collection = Collection::make($handle);
        $collection->routes($route);
        $collection->save();
    }
});

/**
 * A description long enough to pass the default bounds, made distinct by its tail.
 *
 * @param  string  $tail  What makes it unique.
 * @return string The description.
 */
function auditOutputDescription(string $tail): string
{
    return 'A description long enough to sit inside the default bounds, about '.$tail.'.';
}

/**
 * Save a published entry with the given data.
 *
 * @param  string  $collection  The collection handle.
 * @param  string  $id  The entry id, also its slug.
 * @param  array<string, mixed>  $data  The entry's values.
 * @return StatamicEntry The saved entry.
 */
function auditOutputEntry(string $collection, string $id, array $data): StatamicEntry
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
 * Run the command and return its exit status and output.
 *
 * @param  array<string, mixed>  $options  The command's options.
 * @return array{0: int, 1: string} The exit status and everything it printed.
 */
function auditOutputRun(array $options = []): array
{
    $status = Artisan::call('seo:audit', $options);

    return [$status, Artisan::output()];
}

/**
 * A run's JSON output, decoded.
 *
 * @param  string  $output  The JSON the command printed.
 * @return array<string, mixed> The decoded report.
 */
function auditOutputJson(string $output): array
{
    /** @var array<string, mixed> $report */
    $report = json_decode($output, true, flags: JSON_THROW_ON_ERROR);

    return $report;
}

it('prints the summary, then the findings, exactly, in each format', function (string $format): void {
    // Save one page whose description is too short and carries a character outside ASCII
    auditOutputEntry('pages', 'cafe', ['title' => 'The café page title', 'excerpt' => 'Café hours']);

    // Run the audit in the format
    [$status, $output] = auditOutputRun(['--collection' => ['pages'], '--format' => $format]);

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
    auditOutputEntry('pages', 'page', ['title' => 'A page that is fine', 'excerpt' => auditOutputDescription('a page')]);

    // Run the audit naming a collection and a site twice, with another between
    [, $output] = auditOutputRun([
        '--collection' => ['pages', 'pages', 'news'],
        '--site' => ['default', 'default', 'second'],
        '--format' => 'json',
    ]);

    // Expect each named once, as lists
    $report = auditOutputJson($output);
    expect($report['collections'])->toBe(['pages', 'news'])
        ->and($report['sites'])->toBe(['default', 'second'])
        ->and($output)->toContain("\"collections\": [\n        \"pages\",\n        \"news\"\n    ],")
        ->and($output)->toContain("\"sites\": [\n        \"default\",\n        \"second\"\n    ],");
});

it('reads the configured collections, trimmed, and skips any that is not a handle', function (): void {
    // Configure a padded handle, blank strings and a number
    config(['aether-seo.audit.collections' => [' news ', '', '   ', 5]]);

    // Run the audit
    [$status, $output] = auditOutputRun(['--format' => 'json']);

    // Expect only the trimmed handle
    expect($status)->toBe(0)
        ->and(auditOutputJson($output)['collections'])->toBe(['news']);
});
