<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Seo\Audit;

use RuntimeException;

/**
 * Thrown when the audit cannot query entries through the repository's builder, so
 * it fails rather than reporting that it found nothing.
 */
final class UnreadableEntries extends RuntimeException
{
    /**
     * The exception for a builder the audit cannot query.
     *
     * @param  string  $builder  The class of the builder the entries repository handed back.
     * @return self The exception, naming the builder.
     */
    public static function forBuilder(string $builder): self
    {
        return new self(sprintf(
            'Cannot read entries through [%s]: the audit queries entries through the Stache or Eloquent entries driver only.',
            $builder,
        ));
    }
}
