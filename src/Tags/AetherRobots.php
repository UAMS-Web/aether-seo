<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Seo\Tags;

use Statamic\Tags\Tags;
use UAMSWeb\Aether\Seo\Robots\MetaRobots;

/**
 * Returns the current page's meta robots directives: `{{ aether_robots }}`.
 *
 * The `aether-seo::robots` partial writes them into a `<meta name="robots">`
 * tag; {@see MetaRobots} documents which directives apply and in what order.
 */
class AetherRobots extends Tags
{
    /**
     * The tag handle templates use.
     *
     * @var string
     */
    protected static $handle = 'aether_robots';

    /**
     * The robots directives for the current context.
     *
     * @return string The comma-separated directives, or an empty string when none applies.
     */
    public function index(): string
    {
        // Compose the directives from the current context
        return MetaRobots::content($this->context->all());
    }
}
