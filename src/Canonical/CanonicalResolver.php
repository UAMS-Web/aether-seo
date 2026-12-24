<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Seo\Canonical;

/**
 * One source of an entry's canonical URL.
 *
 * Another add-on or the host registers one through
 * {@see CanonicalUrl::register()}; it runs after the stored override and before
 * the origin, permalink and current-URL sources.
 */
interface CanonicalResolver
{
    /**
     * The canonical URL this source gives for a page, if any.
     *
     * @param  array<array-key, mixed>  $context  The page's Antlers context, with field values as the context holds them.
     * @return string|null The URL, or null to let the next source decide.
     */
    public function resolve(array $context): ?string;
}
