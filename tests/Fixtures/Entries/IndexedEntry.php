<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Seo\Tests\Fixtures\Entries;

use Illuminate\Database\Eloquent\Attributes\Connection;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Attributes\WithoutIncrementing;
use Illuminate\Database\Eloquent\Attributes\WithoutTimestamps;
use Illuminate\Database\Eloquent\Model;

/**
 * A database row per entry, holding the columns the add-on queries: the id, the
 * collection, and a JSON `data` column holding the stored title.
 *
 * It stands in for the table `statamic/eloquent-driver` keeps, so a test can run
 * the add-on's entry queries through Statamic's Eloquent query builder.
 *
 * @property string $id The entry id.
 * @property string $collection The collection handle.
 * @property string $data The entry's values, as JSON.
 */
#[Connection('aether_seo_indexed_entries')]
#[Unguarded]
#[Table(name: 'entries', keyType: 'string')]
#[WithoutIncrementing]
#[WithoutTimestamps]
final class IndexedEntry extends Model {}
