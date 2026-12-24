<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Seo\Console;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Statamic\Entries\Collection;
use Statamic\Facades\Collection as CollectionFacade;
use Statamic\Facades\Site as SiteFacade;
use Statamic\Sites\Site;
use UAMSWeb\Aether\Seo\Audit\AuditReport;
use UAMSWeb\Aether\Seo\Audit\Finding;
use UAMSWeb\Aether\Seo\Audit\MetadataAudit;
use UAMSWeb\Aether\Seo\Entries\UnreadableEntries;

/**
 * `php artisan seo:audit`: reports pages with a missing, placeholder, duplicated or
 * badly sized description or title, and pages set to noindex.
 *
 * It reads the content store only: it saves nothing and makes no request. It exits
 * 0 when nothing is found, 1 when there are findings, and 2 when it could not run.
 */
#[Description('Report pages with a missing, placeholder, duplicated or badly sized description or title, and noindex pages')]
#[Signature('seo:audit
        {--collection=* : A collection to audit; repeat for more. Defaults to aether-seo.audit.collections, or every collection with a route}
        {--site=* : A site to audit; repeat for more. Defaults to every site}
        {--format=table : The output format: table, json or csv}')]
final class AuditCommand extends Command
{
    /**
     * Exit status when the audit could not run: a bad option, no collection to read, or entries it cannot query.
     */
    public const int INVALID = 2;

    /**
     * Run the audit and print the report.
     *
     * @param  MetadataAudit  $audit  The audit.
     * @return int 0 with no findings, 1 with findings, 2 when the audit could not run.
     */
    public function handle(MetadataAudit $audit): int
    {
        // Read and check the options before reading any content
        $format = $this->option('format');
        if (! in_array($format, ['table', 'json', 'csv'], true)) {
            $this->components->error('Unknown --format; use table, json or csv.');

            return self::INVALID;
        }

        $collections = $this->collections();
        $sites = $this->sites();
        if ($collections === null || $sites === null) {
            return self::INVALID;
        }

        // Run the audit, refusing to report on entries it could not read
        try {
            $report = $audit->run($collections, $sites);
        } catch (UnreadableEntries $unreadableEntries) {
            $this->components->error($unreadableEntries->getMessage());

            return self::INVALID;
        }

        // Print the report in the requested format
        match ($format) {
            'json' => $this->printJson($report, $collections, $sites),
            'csv' => $this->printCsv($report, $collections),
            default => $this->printTable($report, $collections),
        };

        return $report->findings === [] ? self::SUCCESS : self::FAILURE;
    }

    /**
     * The collection handles to read, from the option, the config, or every routed collection.
     *
     * @return list<string>|null The handles, or null after reporting an unknown or empty choice.
     */
    private function collections(): ?array
    {
        // Prefer the option, then the config
        $chosen = self::strings($this->option('collection'));
        if ($chosen === []) {
            $configured = config('aether-seo.audit.collections');
            $chosen = self::strings(is_array($configured) ? $configured : []);
        }

        // With neither, read every collection whose entries have a URL
        if ($chosen === []) {
            $default = SiteFacade::default();
            // A narrowing guard for static analysis: the default site is always a site.
            // @pest-mutate-ignore: InstanceOfToTrue
            $site = $default instanceof Site ? $default->handle() : null;
            foreach (CollectionFacade::all() as $collection) {
                // A narrowing guard for static analysis: the repository holds only collections.
                // @pest-mutate-ignore: InstanceOfToTrue
                $handle = $collection instanceof Collection ? $collection->handle() : null;
                if (is_string($handle) && $collection->route($site) !== null) {
                    $chosen[] = $handle;
                }
            }
        }

        // Refuse a handle that names no collection, and an empty choice
        foreach ($chosen as $handle) {
            if (CollectionFacade::findByHandle($handle) === null) {
                $this->components->error("Unknown collection [{$handle}].");

                return null;
            }
        }

        if ($chosen === []) {
            $this->components->error('No collection to audit: none has a route, and none was named.');

            return null;
        }

        return array_values(array_unique($chosen));
    }

    /**
     * The site handles to keep, or an empty list for every site.
     *
     * @return list<string>|null The handles, or null after reporting an unknown one.
     */
    private function sites(): ?array
    {
        // Refuse a handle that names no site
        $chosen = self::strings($this->option('site'));
        foreach ($chosen as $handle) {
            if (! SiteFacade::get($handle) instanceof Site) {
                $this->components->error("Unknown site [{$handle}].");

                return null;
            }
        }

        return array_values(array_unique($chosen));
    }

    /**
     * The summary lines: what was scanned, then the count of each finding type.
     *
     * @param  AuditReport  $report  The report.
     * @param  list<string>  $collections  The collections read.
     * @return list<string> The lines.
     */
    private static function summary(AuditReport $report, array $collections): array
    {
        $lines = ["Scanned {$report->scanned} entries in ".implode(', ', $collections).'; '.count($report->findings).' findings.'];
        foreach ($report->counts() as $type => $count) {
            $lines[] = "  {$type}: {$count}";
        }

        return $lines;
    }

    /**
     * Print the summary, then the findings as a table.
     *
     * @param  AuditReport  $report  The report.
     * @param  list<string>  $collections  The collections read.
     */
    private function printTable(AuditReport $report, array $collections): void
    {
        // The denominator first, so an empty run cannot read as a clean one
        foreach (self::summary($report, $collections) as $line) {
            $this->line($line);
        }

        if ($report->findings !== []) {
            $this->newLine();
            $this->table(
                ['Type', 'Site', 'Collection', 'ID', 'URL', 'Value', 'Detail'],
                array_map(static fn (Finding $finding): array => $finding->toArray(), $report->findings),
            );
        }
    }

    /**
     * Print the report as one JSON object, its summary keys before its findings.
     *
     * @param  AuditReport  $report  The report.
     * @param  list<string>  $collections  The collections read.
     * @param  list<string>  $sites  The sites kept, or an empty list for all.
     */
    private function printJson(AuditReport $report, array $collections, array $sites): void
    {
        $this->line(json_encode([
            'scanned' => $report->scanned,
            'collections' => $collections,
            'sites' => $sites,
            'counts' => $report->counts(),
            'findings' => $report->findings,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    }

    /**
     * Print the summary to standard error, then the findings as CSV with a header row.
     *
     * @param  AuditReport  $report  The report.
     * @param  list<string>  $collections  The collections read.
     */
    private function printCsv(AuditReport $report, array $collections): void
    {
        // Keep standard output to the rows, and print the summary first on standard error
        $errors = $this->getOutput()->getErrorStyle();
        foreach (self::summary($report, $collections) as $line) {
            $errors->writeln($line);
        }

        // Write the header and one row per finding
        $stream = fopen('php://temp', 'r+');
        // A narrowing guard for static analysis: opening a temporary stream does not fail.
        // @pest-mutate-ignore: FalseToTrue
        if ($stream === false) {
            return;
        }

        fputcsv($stream, ['type', 'site', 'collection', 'id', 'url', 'value', 'detail'], escape: '');
        foreach ($report->findings as $finding) {
            fputcsv($stream, $finding->toArray(), escape: '');
        }

        rewind($stream);
        // A narrowing guard for static analysis: reading back a temporary stream does not fail.
        // The stream closes when this method returns and its last reference goes.
        // @pest-mutate-ignore: RemoveStringCast
        $this->getOutput()->write((string) stream_get_contents($stream));
    }

    /**
     * The non-empty strings in a list.
     *
     * @param  mixed  $values  An option or config value.
     * @return list<string> The strings, trimmed.
     */
    private static function strings(mixed $values): array
    {
        $strings = [];
        foreach (is_array($values) ? $values : [] as $value) {
            if (is_string($value) && trim($value) !== '') {
                $strings[] = trim($value);
            }
        }

        return $strings;
    }
}
