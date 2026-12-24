<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Seo\Titles;

use Illuminate\Support\Collection;
use Statamic\Entries\Collection as StatamicCollection;
use Statamic\Entries\Entry;
use Statamic\Facades\Entry as EntryFacade;
use Statamic\Sites\Site;
use Statamic\Stache\Query\EntryQueryBuilder;

/**
 * Keeps composed document titles unique within a collection and site by adding
 * a deterministic ordinal, ` (2)`, ` (3)`, to the entries that collide.
 *
 * A registered title formula calls {@see unique()} with the title it composed
 * and a way to compose a peer's. Only entries whose stored `title` matches can
 * collide, on the assumption that the stored title is part of the composed one,
 * so an index-scoped exact-title lookup gates the work: an entry with a unique
 * stored title composes no peer's title at all.
 */
class TitleOrdinals
{
    /**
     * The entry's composed title, with an ordinal when another entry in the same
     * collection and site composes the same one.
     *
     * Of the colliding entries, the one with the lowest id keeps the plain title
     * and the rest take ` (2)`, ` (3)` and so on in id order, so every entry in
     * the set computes the same numbering.
     *
     * @param  Entry  $entry  The entry whose title is being composed.
     * @param  string  $composed  The title composed for it, without an ordinal.
     * @param  callable(Entry): string  $composedFor  Composes a peer's title, without an ordinal.
     * @return string The composed title, with an ordinal when it collides.
     */
    public function unique(Entry $entry, string $composed, callable $composedFor): string
    {
        // Only entries sharing the stored title can collide
        $name = self::stringValue($entry->get('title'));
        if ($name === '') {
            return $composed;
        }

        // Keep the same-title peers whose composed title matches
        $colliding = $this->entriesWithExactTitle($entry, $name)
            ->filter(static fn (Entry $peer): bool => $composedFor($peer) === $composed);

        // Number the entry among itself and its colliding peers, by id
        $selfId = self::stringValue($entry->id());
        $ordered = $colliding
            ->push($entry)
            ->unique(static fn (Entry $peer): string => self::stringValue($peer->id()))
            ->sortBy(static fn (Entry $peer): string => self::stringValue($peer->id()))
            ->values();
        $position = $ordered->search(static fn (Entry $peer): bool => self::stringValue($peer->id()) === $selfId);

        return is_int($position) && $position > 0 ? $composed.' ('.($position + 1).')' : $composed;
    }

    /**
     * The other entries in the entry's collection and site whose stored title,
     * trimmed, is exactly the given one.
     *
     * @param  Entry  $entry  The entry to compare against, which is left out.
     * @param  string  $title  The trimmed stored title.
     * @return Collection<int, Entry> The matching peers.
     */
    public function entriesWithExactTitle(Entry $entry, string $title): Collection
    {
        // An entry outside a collection has no peers
        $collection = $entry->collection();
        if (! $collection instanceof StatamicCollection) {
            return new Collection;
        }

        // Query by collection and title, so the Stache title index narrows the set
        $query = EntryFacade::query();
        // The Stache entries driver, which the tests run on, always hands back this builder;
        // another driver's builder finds nothing here (#44).
        // @pest-mutate-ignore: InstanceOfToTrue,RemoveEarlyReturn
        if (! $query instanceof EntryQueryBuilder) {
            return new Collection;
        }

        $query->where('collection', $collection->handle());

        // The title clause only lets the Stache title index narrow the set: it allows the
        // whitespace a stored title may carry around it and ignores case, so the filter
        // below compares the trimmed titles exactly.
        $narrowed = $query->where('title', 'regexp', sprintf('^\\s*%s\\s*$', preg_quote($title, '/')));
        // A narrowing guard for static analysis: `where()` hands back the same builder.
        // @pest-mutate-ignore: InstanceOfToTrue
        $candidates = $narrowed instanceof EntryQueryBuilder ? $narrowed->get() : [];

        // Keep entries in the same site with the same title, other than the entry itself
        $siteHandle = self::siteHandle($entry);
        $entryId = $entry->id();

        // The instanceof is a narrowing guard for static analysis: an entry query returns only entries.
        // @pest-mutate-ignore: InstanceOfToTrue
        return new Collection(is_iterable($candidates) ? iterator_to_array($candidates) : [])
            ->filter(static fn (mixed $other): bool => $other instanceof Entry
                && $other->id() !== $entryId
                && self::siteHandle($other) === $siteHandle
                && self::stringValue($other->get('title')) === $title)
            ->values();
    }

    /**
     * The handle of an entry's site.
     *
     * @param  Entry  $entry  The entry.
     * @return string The site handle, or an empty string when it has none.
     */
    private static function siteHandle(Entry $entry): string
    {
        // Read the handle from the entry's site object
        $site = $entry->site();

        // A narrowing guard for static analysis: an entry always resolves a site.
        // @pest-mutate-ignore: InstanceOfToTrue
        $handle = $site instanceof Site ? $site->handle() : null;

        // A narrowing guard for static analysis: a site handle is always a string.
        // @pest-mutate-ignore: EmptyStringToNotEmpty
        return is_string($handle) ? $handle : '';
    }

    /**
     * A stored value as a trimmed string, or an empty string when it is not scalar.
     *
     * @param  mixed  $value  The value.
     * @return string The string.
     */
    private static function stringValue(mixed $value): string
    {
        // A title that is not scalar reads as empty; any other text in its place matches no
        // peer, since no stored title equals it, so the entry still keeps its plain title.
        // @pest-mutate-ignore: EmptyStringToNotEmpty
        return is_scalar($value) ? trim((string) $value) : '';
    }
}
