<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Seo\Sitemaps;

use Statamic\Entries\Entry;
use Statamic\Facades\Stache;
use Statamic\Stache\Indexes\Index;
use Statamic\Stache\Stores\AggregateStore;
use Statamic\Stache\Stores\Store;

/**
 * The sitemap inclusion gates the add-on applies by default.
 *
 * Sitemapamic skips unpublished entries, entries with a `redirect`, entries under
 * Statamic's `protect` scheme and entries with an empty `uri()`, but it never reads
 * the `editors_only` and `password_protected` fields, so a published entry that is
 * not public would otherwise be listed. Sitemapamic reads its `include` mapping as
 * the stored value first and the computed only when that is null, so the editor
 * toggle has its own handle and feeds into the computed: a stored value under the
 * mapped handle would bypass these gates.
 *
 * Two gates are offered. The status gate serves collections whose blueprints carry
 * the status fields; the route gate serves collections that carry none, and lists
 * only an entry the router can resolve. A collection's own rule, registered on
 * {@see SitemapInclusionRules}, can call {@see self::shouldInclude()} to keep the
 * shared status checks.
 */
final class SitemapInclusion
{
    /**
     * The editor toggle that keeps one entry out of the sitemap. Distinct from
     * {@see SitemapamicDefaults::INCLUDE_HANDLE} so a stored value cannot shadow the computed.
     */
    public const string EDITOR_TOGGLE_HANDLE = 'include_in_xml_sitemap';

    /**
     * The status gate mode in `aether-seo.sitemap.inclusion`.
     */
    public const string MODE_STATUS = 'status';

    /**
     * The route gate mode in `aether-seo.sitemap.inclusion`.
     */
    public const string MODE_ROUTE = 'route';

    /**
     * Whether an entry may be listed, from its status fields and the editor toggle.
     *
     * An Editors Only or password-protected entry is excluded whatever the toggle
     * says, so an editor cannot list a URL that is not public. Otherwise a toggle
     * explicitly off excludes, and an absent or true toggle includes.
     *
     * @param  mixed  $editorsOnly  The entry's `editors_only` value.
     * @param  mixed  $passwordProtected  The entry's `password_protected` value.
     * @param  mixed  $editorInclude  The entry's `include_in_xml_sitemap` value.
     * @return bool True when the entry may be listed.
     */
    public static function shouldInclude(mixed $editorsOnly, mixed $passwordProtected, mixed $editorInclude): bool
    {
        // An Editors Only entry answers 404 to visitors
        if ($editorsOnly === true) {
            return false;
        }

        // A password-protected entry is behind a password
        if ((bool) $passwordProtected) {
            return false;
        }

        return $editorInclude !== false;
    }

    /**
     * The status gate for one entry.
     *
     * The values are read with `value()`, so a localization with no copy of its own
     * is gated by its origin's values rather than read as unset.
     *
     * @param  Entry  $entry  The entry.
     * @return bool True when the entry may be listed.
     */
    public static function statusGate(Entry $entry): bool
    {
        return self::shouldInclude(
            $entry->value('editors_only'),
            $entry->value('password_protected'),
            $entry->value(self::EDITOR_TOGGLE_HANDLE),
        );
    }

    /**
     * The route gate for one entry: listed only when the Stache `uri` index holds it.
     *
     * The router resolves a request through that index, while Sitemapamic emits
     * `uri()`, which recomputes a URI the index lacks. An entry saved without a
     * place in its collection's tree has a null indexed URI and answers 404, yet
     * `uri()` would still give it one, so the index is what decides.
     *
     * @param  Entry  $entry  The entry.
     * @return bool True when the router can resolve the entry.
     */
    public static function routeGate(Entry $entry): bool
    {
        return self::isRouted(self::indexedUri($entry));
    }

    /**
     * Whether an indexed URI names a route.
     *
     * @param  string|null  $indexedUri  The entry's URI in the Stache `uri` index.
     * @return bool True for a non-empty URI.
     */
    public static function isRouted(?string $indexedUri): bool
    {
        return $indexedUri !== null && $indexedUri !== '';
    }

    /**
     * The URI the Stache `uri` index holds for an entry.
     *
     * @param  Entry  $entry  The entry.
     * @return string|null The indexed URI, or null when there is none.
     */
    private static function indexedUri(Entry $entry): ?string
    {
        // Resolve the entry store for the entry's collection
        $entries = Stache::store('entries');
        // A narrowing guard for static analysis: the Stache hands back no other type here.
        // @pest-mutate-ignore: InstanceOfToTrue
        $store = $entries instanceof AggregateStore ? $entries->store($entry->collectionHandle()) : null;

        // Read the store's `uri` index
        // A narrowing guard for static analysis: the Stache resolves a store for every collection.
        // @pest-mutate-ignore: InstanceOfToTrue
        $index = $store instanceof Store ? $store->index('uri') : null;

        // Read the entry's indexed URI
        // A narrowing guard for static analysis: the store hands back no other type here.
        // @pest-mutate-ignore: InstanceOfToTrue
        $uri = $index instanceof Index ? $index->get($entry->id()) : null;

        return is_string($uri) ? $uri : null;
    }
}
