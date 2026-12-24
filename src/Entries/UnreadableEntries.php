<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Seo\Entries;

use RuntimeException;

/**
 * Thrown when the entries repository hands back a query builder the add-on cannot
 * call, so a caller can fail rather than read the store as empty.
 */
final class UnreadableEntries extends RuntimeException
{
    /**
     * The exception for a builder the add-on cannot call.
     *
     * @param  string  $builder  The class of the builder the entries repository handed back.
     * @return self The exception, naming the builder.
     */
    public static function forBuilder(string $builder): self
    {
        return new self(sprintf(
            'Cannot read entries through [%s]: entries are queried through the Stache or Eloquent entries driver only.',
            $builder,
        ));
    }
}
