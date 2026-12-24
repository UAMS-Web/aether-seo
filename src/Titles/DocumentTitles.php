<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Seo\Titles;

use Closure;
use Illuminate\Container\Attributes\Singleton;
use Statamic\Entries\Entry;
use Statamic\Facades\Blink;
use Statamic\Facades\Collection;
use Statamic\Stache\Repositories\CollectionRepository;

/**
 * The registry of per-collection document title formulas.
 *
 * A package registers a formula for a collection, and the add-on exposes it as
 * that collection's `document_title` computed field, which the
 * `aether-seo::title` partial prefers over the entry's stored `title`.
 * Registering in a provider's `register()` or `boot()` both work: formulas
 * registered before the application has booted are applied once it has, and
 * later ones at once.
 */
#[Singleton]
class DocumentTitles
{
    /**
     * The registered formulas, by collection handle.
     *
     * @var array<string, Closure(Entry): string>
     */
    private array $formulas = [];

    /**
     * Whether the formulas have been applied as computed fields yet.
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
     * Register the document title formula for a collection's entries.
     *
     * A later registration for the same collection replaces the earlier one.
     *
     * @param  string  $collection  The collection handle.
     * @param  Closure(Entry): string  $title  Composes the `<title>` for one entry.
     */
    public function register(string $collection, Closure $title): void
    {
        // Record the formula, and apply it at once when the others already are
        $this->formulas[$collection] = $title;
        if ($this->applied) {
            $this->computed($collection, $title);
        }
    }

    /**
     * The registered formulas, by collection handle.
     *
     * @return array<string, Closure(Entry): string> The formulas.
     */
    public function all(): array
    {
        return $this->formulas;
    }

    /**
     * Expose every registered formula as its collection's `document_title`
     * computed field, and any registered from now on as it arrives.
     */
    public function apply(): void
    {
        // Register a computed field for each formula recorded so far
        foreach ($this->formulas as $collection => $title) {
            $this->computed($collection, $title);
        }

        $this->applied = true;
    }

    /**
     * Register one formula as a collection's `document_title` computed field.
     *
     * @param  string  $collection  The collection handle.
     * @param  Closure(Entry): string  $title  The formula.
     */
    private function computed(string $collection, Closure $title): void
    {
        // Pass the entry alone, dropping the stored value Statamic also passes
        Collection::computed($collection, 'document_title', static fn (Entry $entry): string => $title($entry));

        // Drop the collection's cached callback list, which a lookup before now would have filled.
        // The key names the class that uses the trait, never a subclass such as the Eloquent driver's.
        Blink::forget(CollectionRepository::class.'::getComputedCallbacks'.$collection);
    }
}
