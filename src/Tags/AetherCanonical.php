<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Seo\Tags;

use Statamic\Tags\Tags;
use UAMSWeb\Aether\Seo\Canonical\CanonicalUrl;

/**
 * Returns the current page's canonical URL: `{{ aether_canonical }}`.
 *
 * The `aether-seo::canonical` partial writes it into a `<link rel="canonical">`
 * tag; {@see CanonicalUrl} documents the order its sources run in.
 */
class AetherCanonical extends Tags
{
    /**
     * The tag handle templates use.
     *
     * @var string
     */
    protected static $handle = 'aether_canonical';

    /**
     * The canonical URL for the current context, unescaped.
     *
     * @return string The URL, or an empty string when no source gives one.
     */
    public function index(): string
    {
        // Resolve the URL from the current context
        return app(CanonicalUrl::class)->resolve($this->context->all());
    }
}
