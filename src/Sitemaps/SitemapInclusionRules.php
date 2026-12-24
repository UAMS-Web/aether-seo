<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Seo\Sitemaps;

use Closure;
use Illuminate\Container\Attributes\Singleton;
use Illuminate\Support\Facades\Log;
use Statamic\Entries\Entry;
use Statamic\Facades\Blink;
use Statamic\Facades\Collection;
use Statamic\Stache\Repositories\CollectionRepository;

/**
 * The registry of per-collection sitemap inclusion rules.
 *
 * The add-on exposes each collection's rule as its `meta_include_in_xml_sitemap`
 * computed field, which Sitemapamic's `include` mapping reads. A collection named
 * in `aether-seo.sitemap.inclusion` gets the status or route gate from
 * {@see SitemapInclusion}; a package that registers a rule for a collection here
 * replaces that default. Registering in a provider's `register()` or `boot()` both
 * work: rules registered before the application has booted are applied once it
 * has, and later ones at once.
 */
#[Singleton]
class SitemapInclusionRules
{
    /**
     * The registered rules, by collection handle.
     *
     * @var array<string, Closure(Entry, mixed): bool>
     */
    private array $rules = [];

    /**
     * Whether the rules have been applied as computed fields yet.
     */
    private bool $applied;

    /**
     * Start with nothing applied.
     *
     * Set here rather than as the property's default, which holds no line a
     * test's coverage can reach.
     */
    public function __construct()
    {
        $this->applied = false;
    }

    /**
     * Register the sitemap inclusion rule for a collection's entries.
     *
     * The rule receives the entry and the value stored under the computed's handle,
     * which is null unless something stored one. It replaces the configured gate
     * for that collection, and a later registration replaces an earlier one.
     *
     * @param  string  $collection  The collection handle.
     * @param  Closure(Entry, mixed): bool  $rule  Decides whether one entry is listed.
     */
    public function register(string $collection, Closure $rule): void
    {
        // Record the rule, and apply it at once when the others already are
        $this->rules[$collection] = $rule;
        if ($this->applied) {
            $this->computed($collection, $rule);
        }
    }

    /**
     * The registered rules, by collection handle.
     *
     * @return array<string, Closure(Entry, mixed): bool> The rules.
     */
    public function all(): array
    {
        return $this->rules;
    }

    /**
     * Expose the configured gates and every registered rule as computed fields,
     * and any rule registered from now on as it arrives.
     */
    public function apply(): void
    {
        // Register each configured gate, then each registered rule over it
        foreach ($this->configuredGates() + $this->rules as $collection => $rule) {
            $this->computed($collection, $rule);
        }

        $this->applied = true;
    }

    /**
     * The default gate for each collection `aether-seo.sitemap.inclusion` names,
     * leaving out the collections a registered rule covers.
     *
     * @return array<string, Closure(Entry, mixed): bool> The gates, by collection handle.
     */
    private function configuredGates(): array
    {
        // Read the configured mode for each collection, naming a value of the wrong shape
        $modes = config('aether-seo.sitemap.inclusion');
        if (! is_array($modes)) {
            Log::warning('aether-seo: sitemap.inclusion is not a map of collection handles to modes; no gate registered.', [
                'inclusion' => $modes,
            ]);

            return [];
        }

        $gates = [];
        foreach ($modes as $collection => $mode) {
            if (! is_string($collection)) {
                Log::warning('aether-seo: a sitemap.inclusion entry has no collection handle as its key; no gate registered for it.', [
                    'key' => $collection,
                    'mode' => $mode,
                ]);

                continue;
            }

            if (isset($this->rules[$collection])) {
                continue;
            }

            // Map the mode to its gate, naming an unknown one rather than guessing
            $gate = match ($mode) {
                SitemapInclusion::MODE_STATUS => SitemapInclusion::statusGate(...),
                SitemapInclusion::MODE_ROUTE => SitemapInclusion::routeGate(...),
                default => null,
            };
            if ($gate === null) {
                Log::warning('aether-seo: unknown sitemap inclusion mode for a collection; no gate registered.', [
                    'collection' => $collection,
                    'mode' => $mode,
                    'expected' => [SitemapInclusion::MODE_STATUS, SitemapInclusion::MODE_ROUTE],
                ]);

                continue;
            }

            $gates[$collection] = static fn (Entry $entry, mixed $stored): bool => $gate($entry);
        }

        return $gates;
    }

    /**
     * Register one rule as a collection's inclusion computed field.
     *
     * @param  string  $collection  The collection handle.
     * @param  Closure(Entry, mixed): bool  $rule  The rule.
     */
    private function computed(string $collection, Closure $rule): void
    {
        Collection::computed($collection, SitemapamicDefaults::INCLUDE_HANDLE, static fn (Entry $entry, mixed $stored): bool => $rule($entry, $stored));

        // Drop the collection's cached callback list, which a lookup before now would have filled.
        // The key names the class that uses the trait, never a subclass such as the Eloquent driver's.
        Blink::forget(CollectionRepository::class.'::getComputedCallbacks'.$collection);
    }
}
