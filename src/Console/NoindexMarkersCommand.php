<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Seo\Console;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Statamic\Console\RunsInPlease;
use UAMSWeb\Aether\Seo\Robots\NoindexMarkers;
use UAMSWeb\Aether\Seo\Robots\SiteIndexing;

/**
 * Rebuilds the noindex marker files from the stored settings.
 *
 * For a deployment, or a setting that arrived with a content change rather than
 * a save in the Control Panel.
 */
#[Description("Rebuild the marker files that keep a site's PDFs and images out of search results")]
#[Signature('seo:noindex-markers')]
final class NoindexMarkersCommand extends Command
{
    use RunsInPlease;

    /**
     * Rebuild the markers and say which sites they cover.
     *
     * @return int Success, or failure when a marker could not be written or removed.
     */
    public function handle(): int
    {
        $failed = NoindexMarkers::sync();
        foreach ($failed as $file) {
            $this->components->error('Could not write or remove '.$file);
        }

        if ($failed !== []) {
            return self::FAILURE;
        }

        $sites = SiteIndexing::discouragedSites();
        $this->components->info($sites === []
            ? 'No site discourages search engines; there are no markers in '.NoindexMarkers::directory()
            : 'Markers in '.NoindexMarkers::directory().' for: '.implode(', ', $sites));

        return self::SUCCESS;
    }
}
