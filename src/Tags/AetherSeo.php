<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Seo\Tags;

use ArrayAccess;
use Statamic\Assets\Asset;
use Statamic\Fields\Value;
use Statamic\Tags\Tags;

/**
 * Picks the values the `aether-seo::seo_meta` partial writes into the head, from
 * the field chains `config/aether-seo.php` names under `head`.
 *
 * Each method reads the current context, so a host that names its own fields in
 * the config feeds the same tags from them. The partial keeps the escaping and the
 * guards; these methods only choose which field's value it receives.
 */
class AetherSeo extends Tags
{
    /**
     * The tag handle templates use: `{{ aether_seo:description }}`.
     *
     * @var string
     */
    protected static $handle = 'aether_seo';

    /**
     * The first value from the description chain that is set, as stored.
     *
     * A rich-text value comes back as its array, unchanged: the partial drops it,
     * so the tag it would feed is omitted rather than failing the page.
     *
     * @return mixed The first value that is set, or an empty string when none is.
     */
    public function description(): mixed
    {
        // Return the first set value of the configured description fields
        return $this->firstFromChain('aether-seo.head.description') ?? '';
    }

    /**
     * The asset id of the first image from the image chain that is set.
     *
     * Glide resolves the id, which keeps the asset's focal point; an asset's
     * augmented array, which an Antlers assignment would otherwise pass, makes
     * Glide throw a `TypeError` that its own handler does not catch.
     *
     * @return string The asset id, or an empty string when no image is set.
     */
    public function image(): string
    {
        // Reduce the first set image to its asset id
        return self::assetId($this->firstFromChain('aether-seo.head.image'));
    }

    /**
     * The keywords for the current collection, when the config lists it.
     *
     * The entry under `head.keywords` keyed by the collection's handle names the
     * field and the key of each row that holds one keyword. Empty keywords are
     * dropped.
     *
     * @return list<mixed> The keyword values in field order, or none for a collection the config does not list.
     */
    public function keywords(): array
    {
        // Find the keyword source configured for this collection, if any
        $source = config('aether-seo.head.keywords.'.self::collectionHandle($this->context->get('collection')));
        if (! is_array($source) || ! is_string($source['field'] ?? null) || ! is_string($source['key'] ?? null)) {
            return [];
        }

        // Read the field's rows
        $rows = self::resolve($this->context->get($source['field']));
        if (! is_iterable($rows)) {
            return [];
        }

        // Take each row's keyword, dropping the empty ones; an augmented replicator row is
        // a `Values` object, which is read by key as an array is
        $keywords = [];
        foreach ($rows as $row) {
            $row = self::resolve($row);
            $keyword = is_array($row) || $row instanceof ArrayAccess ? self::resolve($row[$source['key']] ?? null) : null;
            if (self::isSet($keyword)) {
                $keywords[] = $keyword;
            }
        }

        return $keywords;
    }

    /**
     * The first value that is set among the context fields a config key lists.
     *
     * @param  string  $configKey  The config key holding the list of field handles.
     * @return mixed The first set value, or null when none is set.
     */
    private function firstFromChain(string $configKey): mixed
    {
        // Read the configured chain, ignoring anything that is not a field handle
        $chain = config($configKey);
        if (! is_array($chain)) {
            return null;
        }

        // Return the first field whose value is set
        foreach ($chain as $field) {
            if (! is_string($field)) {
                continue;
            }

            $value = self::resolve($this->context->get($field));
            if (self::isSet($value)) {
                return $value;
            }
        }

        return null;
    }

    /**
     * Whether a value counts as set, as an Antlers condition would read it.
     *
     * @param  mixed  $value  The resolved value.
     * @return bool True for a non-empty value.
     */
    private static function isSet(mixed $value): bool
    {
        // Count a collection or array by its items, anything else by its truth
        if (is_countable($value)) {
            return count($value) > 0;
        }

        return (bool) $value;
    }

    /**
     * A context value with any field `Value` wrapper removed.
     *
     * @param  mixed  $value  The value as the context holds it.
     * @return mixed The underlying value.
     */
    private static function resolve(mixed $value): mixed
    {
        // Unwrap an augmented field value
        return $value instanceof Value ? $value->value() : $value;
    }

    /**
     * The id of an image value, whatever shape the context holds it in.
     *
     * @param  mixed  $image  An asset, an asset's augmented array, or an id.
     * @return string The asset id, or an empty string when there is none.
     */
    private static function assetId(mixed $image): string
    {
        // Read the id from an asset, its augmented array, or the id itself
        $id = match (true) {
            $image instanceof Asset => $image->id(),
            is_array($image) => self::resolve($image['id'] ?? null),
            default => $image,
        };

        return is_string($id) ? $id : '';
    }

    /**
     * The handle of the collection a context value names.
     *
     * @param  mixed  $collection  The context's `collection` value.
     * @return string The handle, or an empty string when there is none.
     */
    private static function collectionHandle(mixed $collection): string
    {
        // Read the handle from a collection object or its augmented array
        $collection = self::resolve($collection);
        $handle = match (true) {
            is_object($collection) && method_exists($collection, 'handle') => $collection->handle(),
            is_array($collection) => self::resolve($collection['handle'] ?? null),
            default => null,
        };

        // A handle that is not a string reads as no collection; any other text in its place
        // names no configured collection either, so the tag still finds no keyword source.
        // @pest-mutate-ignore: EmptyStringToNotEmpty
        return is_string($handle) ? $handle : '';
    }
}
