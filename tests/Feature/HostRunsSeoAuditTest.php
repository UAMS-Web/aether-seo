<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Seo\Tests\Feature;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * Host-bound: `seo:audit` runs against a real host's content, prints a report
 * whose counts match its findings, and leaves the content untouched.
 *
 * This class extends the HOST application's `Tests\TestCase`, so it runs only
 * from the root of the host described in `docs/DEVELOPMENT.md`.
 *
 * @command  php artisan test vendor/uams-web/aether-seo/tests/Feature/HostRunsSeoAuditTest.php
 */
final class HostRunsSeoAuditTest extends TestCase
{
    /**
     * The JSON report covers the host's entries and changes no content file.
     */
    public function test_the_audit_reads_the_host_content_without_changing_it(): void
    {
        // Record every content file's hash
        $hashes = static fn (): array => collect(File::allFiles(base_path('content')))
            ->mapWithKeys(static fn (\SplFileInfo $file): array => [$file->getPathname() => hash_file('sha256', $file->getPathname())])
            ->sortKeys()->all();
        $before = $hashes();

        // Run the audit through the host's console kernel
        $status = Artisan::call('seo:audit', ['--format' => 'json']);
        $report = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);

        // Expect a report of at least one entry, counts that add up to the findings, a matching status, and no change
        $this->assertIsArray($report);
        $this->assertGreaterThan(0, $report['scanned']);
        $this->assertIsArray($report['counts']);
        $this->assertIsArray($report['findings']);
        $this->assertSame(count($report['findings']), array_sum($report['counts']));
        $this->assertSame($report['findings'] === [] ? 0 : 1, $status);
        $this->assertNotSame([], $before);
        $this->assertSame($before, $hashes());
    }
}
