<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Seo\Canonical;

use Illuminate\Container\Attributes\Singleton;
use Statamic\Fields\Value;

/**
 * Chooses a page's canonical URL from an ordered chain of sources.
 *
 * The chain, highest first:
 *
 * 1. the stored override (`canonical.override_field`, `robots_canonical_meta` by
 *    default), when it is an absolute `http` or `https` URL;
 * 2. each resolver registered through {@see register()}, in registration order;
 * 3. the origin entry's URL, when the page is a localization and its
 *    `canonical.origin_toggle` field (`canonical_from_origin` by default) is on;
 * 4. the page's own `permalink`;
 * 5. the `current_url`, for a page that is not an entry.
 *
 * The first source that gives a URL wins. The URL is returned unescaped; the
 * `aether-seo::canonical` partial escapes it.
 */
#[Singleton]
class CanonicalUrl
{
    /**
     * The resolvers other add-ons and the host registered, in order.
     *
     * @var list<CanonicalResolver>
     */
    private array $resolvers = [];

    /**
     * Add a source that runs after the stored override and before the origin,
     * permalink and current-URL sources.
     *
     * @param  CanonicalResolver  $resolver  The source to add, after any registered before it.
     */
    public function register(CanonicalResolver $resolver): void
    {
        // Append the resolver to the registered list
        $this->resolvers[] = $resolver;
    }

    /**
     * The canonical URL for a page.
     *
     * @param  array<array-key, mixed>  $context  The page's Antlers context.
     * @return string The URL, or an empty string when no source gives one.
     */
    public function resolve(array $context): string
    {
        // Take the stored override first, when it is a valid absolute URL
        $override = self::value($context, self::configuredField('override_field', 'robots_canonical_meta'));
        if (is_string($override) && self::isAbsoluteHttpUrl(trim($override))) {
            return trim($override);
        }

        // Then each registered resolver, in order
        foreach ($this->resolvers as $resolver) {
            $url = $resolver->resolve($context);
            if (is_string($url) && $url !== '') {
                return $url;
            }
        }

        // Then the origin entry, when a localization opts in
        $origin = self::originUrl($context);
        if ($origin !== '' && self::value($context, self::configuredField('origin_toggle', 'canonical_from_origin'))) {
            return $origin;
        }

        // Then the page's own URL, then the current URL
        foreach (['permalink', 'current_url'] as $field) {
            $url = self::value($context, $field);
            if (is_string($url) && $url !== '') {
                return $url;
            }
        }

        return '';
    }

    /**
     * Whether a value is an absolute URL with an `http` or `https` scheme and a host.
     *
     * @param  string  $url  The value to check.
     * @return bool True for an absolute http(s) URL.
     */
    public static function isAbsoluteHttpUrl(string $url): bool
    {
        // Require a well-formed URL, a web scheme and a host
        if (filter_var($url, FILTER_VALIDATE_URL) === false) {
            return false;
        }

        // A URL that passes the filter always has a scheme, so the cast never meets null.
        // @pest-mutate-ignore: RemoveStringCast
        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));

        // An http(s) URL that passes the filter always has a non-empty host, so neither the
        // cast nor the comparison with an empty string can change the answer.
        // @pest-mutate-ignore: RemoveStringCast,EmptyStringToNotEmpty
        return in_array($scheme, ['http', 'https'], true) && (string) parse_url($url, PHP_URL_HOST) !== '';
    }

    /**
     * The field handle a `canonical` config key names.
     *
     * @param  string  $key  The key under `aether-seo.canonical`.
     * @param  string  $default  The handle to use when the key holds no string.
     * @return string The field handle.
     */
    private static function configuredField(string $key, string $default): string
    {
        // Read the handle, falling back to the default for a missing or non-string value
        $handle = config('aether-seo.canonical.'.$key);

        return is_string($handle) && $handle !== '' ? $handle : $default;
    }

    /**
     * A context value with any field `Value` wrapper removed.
     *
     * @param  array<array-key, mixed>  $context  The page's Antlers context.
     * @param  string  $key  The context key.
     * @return mixed The underlying value, or null when the key is absent.
     */
    public static function value(array $context, string $key): mixed
    {
        // Read the key and unwrap an augmented field value
        $value = $context[$key] ?? null;

        return $value instanceof Value ? $value->value() : $value;
    }

    /**
     * The absolute URL of the page's origin entry, if it has one.
     *
     * @param  array<array-key, mixed>  $context  The page's Antlers context.
     * @return string The origin's URL, or an empty string when there is no origin.
     */
    private static function originUrl(array $context): string
    {
        // Read the URL from an origin entry object or its augmented array
        $origin = self::value($context, 'origin');
        $url = match (true) {
            is_object($origin) && method_exists($origin, 'absoluteUrl') => $origin->absoluteUrl(),
            is_array($origin) => $origin['permalink'] ?? null,
            default => null,
        };
        $url = $url instanceof Value ? $url->value() : $url;

        return is_string($url) ? $url : '';
    }
}
