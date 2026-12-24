<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Seo\Tests\Fixtures\Entries;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Statamic\Contracts\Entries\QueryBuilder;
use Statamic\Entries\Entry;
use Statamic\Entries\EntryCollection;
use Statamic\Facades\Entry as EntryFacade;
use Statamic\Facades\Stache;
use Statamic\Query\EloquentQueryBuilder;
use Statamic\Stache\Stores\AggregateStore;
use Statamic\Stache\Stores\Store;

/**
 * An entry query builder on Statamic's Eloquent base, as `statamic/eloquent-driver`'s
 * is, over the {@see IndexedEntry} rows.
 *
 * The rows answer the query in the database; each matching row is then read back as
 * the entry the Stache holds, so a test sees the same entries on either path.
 */
final class IndexedEntryQueryBuilder extends EloquentQueryBuilder implements QueryBuilder
{
    /**
     * Index the entries the Stache holds now, and make `Entry::query()` hand back this builder.
     *
     * The rows live in an in-memory SQLite database, so each test and each parallel
     * worker has its own. Entries saved afterwards are not indexed.
     */
    public static function install(): void
    {
        // Read the entries through the Stache before the builder is swapped
        $rows = [];
        foreach (EntryFacade::all() as $entry) {
            if ($entry instanceof Entry) {
                $id = $entry->id();
                $title = $entry->get('title');
                $rows[] = [
                    'id' => is_scalar($id) ? (string) $id : '',
                    'collection' => $entry->collectionHandle(),
                    'title' => is_scalar($title) ? (string) $title : null,
                ];
            }
        }

        // Create the table on its own in-memory connection, and fill it
        config(['database.connections.aether_seo_indexed_entries' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']]);
        Schema::connection('aether_seo_indexed_entries')->create('entries', static function (Blueprint $table): void {
            $table->string('id')->primary();
            $table->string('collection');
            $table->string('title')->nullable();
        });
        IndexedEntry::query()->insert($rows);

        // Hand back this builder for every entry query
        app()->bind(QueryBuilder::class, static fn (): self => new self(IndexedEntry::query()));
    }

    /**
     * Turn the matching rows into entries.
     *
     * @param  Collection<int, IndexedEntry>  $items  The rows.
     * @param  array<int, string>  $columns  The selected columns, which are ignored.
     * @return EntryCollection The entries.
     */
    #[\Override]
    protected function transform($items, $columns = ['*']): EntryCollection
    {
        // Read each row's entry from its collection's store, not through a query, which would come back here
        $store = Stache::store('entries');
        if (! $store instanceof AggregateStore) {
            throw new RuntimeException('The Stache has no entries store.');
        }

        $entries = $items->map(static function (IndexedEntry $row) use ($store): mixed {
            $collectionStore = $store->store($row->collection);

            return $collectionStore instanceof Store ? $collectionStore->getItem($row->id) : null;
        });

        return EntryCollection::make($entries->filter()->values()->all());
    }
}
