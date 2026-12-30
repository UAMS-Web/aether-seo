<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Seo\Robots;

use Statamic\Contracts\Globals\GlobalSet as GlobalSetContract;
use Statamic\Facades\GlobalSet;
use Statamic\Facades\Site;
use Statamic\Globals\Variables;
use Statamic\Sites\Site as StatamicSite;

/**
 * Reads each site's "discourage search engines" setting.
 *
 * The setting is the `robots.meta_discourage_field` toggle on the
 * `robots.meta_global` global set. A site that has not set it takes the value of
 * the site its global values are localized from. Either config key set to null
 * turns the setting off.
 */
final class SiteIndexing
{
    /**
     * Whether the site asks search engines not to index it.
     *
     * @param  string  $site  The site handle.
     * @return bool True when the toggle is on for that site.
     */
    public static function discouraged(string $site): bool
    {
        // Read the configured handles; either one set to null turns the check off
        $global = config('aether-seo.robots.meta_global');
        $field = config('aether-seo.robots.meta_discourage_field');
        $set = is_string($global) ? GlobalSet::findByHandle($global) : null;

        // Read the toggle from the global set's variables for the site, falling back to its origin
        $variables = $set instanceof GlobalSetContract ? $set->in($site) : null;

        // Accept a real boolean and the scalar spellings an import can leave
        return is_string($field) && $variables instanceof Variables && filter_var($variables->value($field), FILTER_VALIDATE_BOOLEAN);
    }

    /**
     * The handles of the sites that ask not to be indexed.
     *
     * @return list<string> The handles, in the order the sites are configured.
     */
    public static function discouragedSites(): array
    {
        return array_values(array_filter(self::sites(), self::discouraged(...)));
    }

    /**
     * Whether every site asks not to be indexed.
     *
     * @return bool True when the setting is on for each configured site.
     */
    public static function discouragedEverywhere(): bool
    {
        return count(self::discouragedSites()) === count(self::sites());
    }

    /**
     * The handles of the configured sites.
     *
     * @return list<string> The handles.
     */
    private static function sites(): array
    {
        $handles = [];
        $sites = Site::all();
        foreach (is_iterable($sites) ? $sites : [] as $site) {
            // A narrowing guard for static analysis: every item is a site.
            // owner: @joshdaugherty, review: 2027-01-29
            // @pest-mutate-ignore: InstanceOfToTrue
            $handle = $site instanceof StatamicSite ? $site->handle() : null;
            if (is_string($handle)) {
                $handles[] = $handle;
            }
        }

        return $handles;
    }
}
