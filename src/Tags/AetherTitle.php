<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Seo\Tags;

use Statamic\Facades\Antlers;
use Statamic\Facades\Site;
use Statamic\Fields\Value;
use Statamic\Sites\Site as StatamicSite;
use Statamic\Support\Html;
use Statamic\Support\Str;
use Statamic\Tags\Tags;

/**
 * Composes the document `<title>` text: `{{ aether_title }}`.
 *
 * A taxonomy term page, and a collection `titles.archive_collections` lists,
 * get a descriptive heading from the `titles.heading_partial` partial followed by
 * the site name. Every other page gets its `document_title` computed, then its
 * stored `title`, then the site name, with tags stripped and entities encoded.
 */
class AetherTitle extends Tags
{
    /**
     * The tag handle templates use.
     *
     * @var string
     */
    protected static $handle = 'aether_title';

    /**
     * The `<title>` text for the current page, ready to output.
     *
     * @return string The title, escaped.
     */
    public function index(): string
    {
        $context = $this->context->all();

        // A term page, or a collection standing in for a taxonomy archive, gets the descriptive heading
        $taxonomy = self::handleOf(self::unwrap($context['taxonomy'] ?? null));
        if ($taxonomy === '') {
            $archives = config('aether-seo.titles.archive_collections');
            $collection = self::handleOf(self::unwrap($context['collection'] ?? null));
            $taxonomy = is_array($archives) && is_string($archives[$collection] ?? null) ? $archives[$collection] : '';
            $context['taxonomy'] = $taxonomy;
        }

        if ($taxonomy !== '') {
            return $this->heading($context).$this->siteNameSuffix($context);
        }

        // Every other page: the computed title, then the stored title, then the site name,
        // skipping a null, empty or false value as the layout's `??` did
        foreach (['document_title', 'title'] as $key) {
            $value = self::unwrap($context[$key] ?? null);
            if (! in_array($value, [null, '', false, []], true)) {
                return is_scalar($value) ? self::escape((string) $value) : '';
            }
        }

        return self::escape($this->siteName($context));
    }

    /**
     * The descriptive heading for a term archive: `{{ aether_title:term_heading }}`.
     *
     * The phrase `titles.term_headings` gives for the taxonomy precedes the term
     * title, and a taxonomy with no phrase gets the term title alone. The term
     * title is stripped of tags and entity-encoded. The `taxonomy` parameter, when
     * given, replaces the context's taxonomy.
     *
     * @return string The heading, escaped.
     */
    public function termHeading(): string
    {
        // Read the taxonomy from the parameter, then the context
        $taxonomy = self::handleOf($this->params->get('taxonomy') ?? self::unwrap($this->context->get('taxonomy')));

        // Escape the term title, and put the taxonomy's phrase before it
        $title = self::unwrap($this->context->get('title'));
        $name = is_scalar($title) ? self::escape((string) $title) : '';
        $phrases = config('aether-seo.titles.term_headings');
        $phrase = is_array($phrases) && is_string($phrases[$taxonomy] ?? null) ? $phrases[$taxonomy] : '';

        return $phrase === '' ? $name : $phrase.' '.$name;
    }

    /**
     * The heading the configured partial renders for a term archive, trimmed.
     *
     * @param  array<array-key, mixed>  $context  The page context, with `taxonomy` set.
     * @return string The heading.
     */
    private function heading(array $context): string
    {
        // Render the configured partial, falling back to the add-on's own
        $partial = config('aether-seo.titles.heading_partial');
        $view = is_string($partial) && $partial !== '' ? $partial : 'aether-seo::term_heading';

        // Render it through the partial tag, which resolves a namespaced, dotted or underscored name
        $context['aether_seo_heading_view'] = $view;

        return trim((string) Antlers::parse('{{ partial :src="aether_seo_heading_view" }}', $context, true));
    }

    /**
     * The separator and site name that follow a term-archive heading.
     *
     * @param  array<array-key, mixed>  $context  The page context.
     * @return string The suffix, or an empty string when `titles.separator` is not a string.
     */
    private function siteNameSuffix(array $context): string
    {
        // Join the configured separator and the site name
        $separator = config('aether-seo.titles.separator');

        return is_string($separator) ? $separator.$this->siteName($context) : '';
    }

    /**
     * The current site's name, from the context or the current site.
     *
     * @param  array<array-key, mixed>  $context  The page context.
     * @return string The site name.
     */
    private function siteName(array $context): string
    {
        // Read the name from the context's site, then from the current site
        $site = self::unwrap($context['site'] ?? null);
        $name = match (true) {
            is_object($site) && method_exists($site, 'name') => $site->name(),
            is_array($site) => self::unwrap($site['name'] ?? null),
            default => self::currentSiteName(),
        };

        return is_scalar($name) ? (string) $name : '';
    }

    /**
     * The current site's name.
     *
     * @return string|null The name, or null when there is no current site.
     */
    private static function currentSiteName(): ?string
    {
        // Read the name from the current site object
        $site = Site::current();

        // A narrowing guard for static analysis: the current site is always a site.
        // @pest-mutate-ignore: InstanceOfToTrue
        $name = $site instanceof StatamicSite ? $site->name() : null;

        return is_string($name) ? $name : null;
    }

    /**
     * A value with its tags stripped and its entities encoded, as the site's
     * `strip_tags | entities` modifiers did.
     *
     * @param  string  $value  The value.
     * @return string The escaped value.
     */
    private static function escape(string $value): string
    {
        // Strip the markup, then encode what is left
        $stripped = Str::stripTags($value);

        // A narrowing guard for static analysis: stripping tags from a string gives a string.
        // @pest-mutate-ignore: EmptyStringToNotEmpty
        return Html::entities(is_string($stripped) ? $stripped : '');
    }

    /**
     * A value with any field `Value` wrapper removed.
     *
     * @param  mixed  $value  The value.
     * @return mixed The underlying value.
     */
    private static function unwrap(mixed $value): mixed
    {
        return $value instanceof Value ? $value->value() : $value;
    }

    /**
     * The handle of a taxonomy or collection value, whatever shape it is in.
     *
     * @param  mixed  $value  An object with `handle()`, its augmented array, or a handle.
     * @return string The handle, or an empty string when there is none.
     */
    private static function handleOf(mixed $value): string
    {
        // Read the handle from an object, an augmented array, or a string
        $handle = match (true) {
            is_object($value) && method_exists($value, 'handle') => $value->handle(),
            is_array($value) => self::unwrap($value['handle'] ?? null),
            default => $value,
        };

        return is_string($handle) ? $handle : '';
    }
}
