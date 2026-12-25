<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Seo\Robots;

use Statamic\Contracts\Globals\GlobalSet as GlobalSetContract;
use Statamic\Facades\GlobalSet;
use Statamic\Facades\Site;
use Statamic\Globals\Variables;
use Statamic\Sites\Site as StatamicSite;
use UAMSWeb\Aether\Seo\Canonical\CanonicalUrl;

/**
 * Composes the `content` of a page's `<meta name="robots">` tag.
 *
 * When the site-wide setting is on (the `robots.meta_global` global set's
 * `robots.meta_discourage_field` toggle, read for the current site), every page
 * gets `noindex, nofollow`, whatever the entry stores. Otherwise the entry's
 * toggles are combined, in the order {@see DIRECTIVES} lists them, into one
 * comma-separated value. `robots_odp_meta` (noodp) is stored but never emitted,
 * because no search engine reads the directive.
 *
 * The entry's toggles are read from the Antlers context, whose augmented values
 * fall back to the origin entry's, so a localization without its own values
 * inherits its origin's directives.
 */
final class MetaRobots
{
    /**
     * The directives an entry can set, in the order they are emitted, keyed to
     * the toggle field that sets each.
     *
     * @var array<string, string>
     */
    public const array DIRECTIVES = [
        'noindex' => 'robots_index_meta',
        'nofollow' => 'robots_follow_meta',
        'noimageindex' => 'robots_imageindex_meta',
        'noarchive' => 'robots_archive_meta',
        'nosnippet' => 'robots_snippet_meta',
    ];

    /**
     * The value every page carries while the site-wide setting is on.
     *
     * @var string
     */
    public const string SITE_WIDE = 'noindex, nofollow';

    /**
     * The robots `content` value for a page.
     *
     * @param  array<array-key, mixed>  $context  The page's Antlers context.
     * @return string The comma-separated directives, or an empty string when none applies.
     */
    public static function content(array $context): string
    {
        // Let the site-wide setting win over anything the entry stores
        if (self::siteDiscouragesIndexing()) {
            return self::SITE_WIDE;
        }

        // Collect the entry's directives in their fixed order
        $directives = [];
        foreach (self::DIRECTIVES as $directive => $field) {
            if (self::isOn(CanonicalUrl::value($context, $field))) {
                $directives[] = $directive;
            }
        }

        return implode(', ', $directives);
    }

    /**
     * Whether the current site's settings ask search engines not to index it.
     *
     * @return bool True when the configured toggle is on for the current site.
     */
    private static function siteDiscouragesIndexing(): bool
    {
        // Read the configured handles; either one set to null turns the check off
        $global = config('aether-seo.robots.meta_global');
        $field = config('aether-seo.robots.meta_discourage_field');
        $set = is_string($global) ? GlobalSet::findByHandle($global) : null;

        // Read the toggle from the global set's variables for the current site, falling back to its origin
        $site = Site::current();
        // A narrowing guard for static analysis: the current site is always a site.
        // @pest-mutate-ignore: InstanceOfToTrue
        $handle = $site instanceof StatamicSite ? $site->handle() : null;
        $variables = $set instanceof GlobalSetContract && is_string($handle) ? $set->in($handle) : null;

        return is_string($field) && $variables instanceof Variables && self::isOn($variables->value($field));
    }

    /**
     * Whether a stored toggle value is on.
     *
     * @param  mixed  $value  The stored value: a boolean, or the string or number an import wrote.
     * @return bool True for `true`, `1`, `"1"`, `"true"`, `"on"` and `"yes"`; false for anything else, an array included.
     */
    private static function isOn(mixed $value): bool
    {
        // Accept a real boolean and the scalar spellings an import can leave
        return filter_var($value, FILTER_VALIDATE_BOOLEAN);
    }
}
