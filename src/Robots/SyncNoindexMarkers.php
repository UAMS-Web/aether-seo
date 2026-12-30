<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Seo\Robots;

use Illuminate\Support\Facades\Log;
use Statamic\Facades\Blink;
use Statamic\Facades\CP\Toast;

/**
 * Updates the marker files when the settings or the sites change.
 *
 * A marker that cannot be written is logged and shown to the person saving, and
 * the save goes through.
 */
final class SyncNoindexMarkers
{
    /**
     * Bring the markers up to date and report what failed.
     */
    public function handle(): void
    {
        // Statamic announces a saved value before it clears its list of the set's
        // localizations, so one made by this save would still read as missing
        $global = config('aether-seo.robots.meta_global');
        if (is_string($global)) {
            Blink::forget('global-set-localizations-'.$global);
        }

        $failed = NoindexMarkers::sync();
        if ($failed === []) {
            return;
        }

        Log::warning('aether-seo: the noindex markers could not be updated, so files may not follow the search engine setting.', ['files' => $failed]);
        Toast::error('The setting was saved, but files such as PDFs and images may not follow it yet. Ask an administrator to run "php artisan seo:noindex-markers".');
    }
}
