<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Seo\Tests\Fixtures\Entries;

use Statamic\Contracts\Entries\QueryBuilder;

/**
 * An entry query builder built on neither of Statamic's query bases, as a third-party
 * entries driver could hand back. The add-on cannot call it.
 */
final class OpaqueEntryQueryBuilder implements QueryBuilder {}
