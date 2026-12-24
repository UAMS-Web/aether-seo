<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Seo\Entries;

use Statamic\Facades\Entry as EntryFacade;
use Statamic\Query\Builder;
use Statamic\Query\EloquentQueryBuilder;

/**
 * A fresh entry query, narrowed to a builder whose methods the add-on can call.
 *
 * Statamic types `Entry::query()` as an interface that declares no methods. Each
 * entries driver hands back a builder built on one of two base classes: the Stache
 * driver's extends {@see Builder}, and the Eloquent driver's (`statamic/eloquent-driver`)
 * extends {@see EloquentQueryBuilder}. Both take `where()`, `whereIn()` and `get()`.
 */
final class EntryQuery
{
    /**
     * A new query over every entry.
     *
     * @return Builder|EloquentQueryBuilder|null The builder, or null when the entries
     *                                           repository hands back one built on neither base.
     */
    public static function make(): Builder|EloquentQueryBuilder|null
    {
        // Keep the builder only when it is built on a base this add-on can call
        $query = EntryFacade::query();

        return $query instanceof Builder || $query instanceof EloquentQueryBuilder ? $query : null;
    }

    /**
     * The class of the builder the entries repository hands back, to name in a message.
     *
     * @return string The class name.
     */
    public static function builderClass(): string
    {
        return EntryFacade::query()::class;
    }
}
