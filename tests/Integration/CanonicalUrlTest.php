<?php

declare(strict_types=1);

use Statamic\Fields\Value;
use UAMSWeb\Aether\Seo\Canonical\CanonicalResolver;
use UAMSWeb\Aether\Seo\Canonical\CanonicalUrl;

/**
 * `CanonicalUrl` read directly: the sources it skips when they give nothing, the
 * URLs it accepts as an override, and the configured field names it falls back from.
 */

/**
 * A resolver that answers with a fixed value.
 *
 * @param  string|null  $url  What it answers.
 * @return CanonicalResolver The resolver.
 */
function canonicalUrlResolver(?string $url): CanonicalResolver
{
    return new readonly class($url) implements CanonicalResolver
    {
        public function __construct(private ?string $url) {}

        public function resolve(array $context): ?string
        {
            return $this->url;
        }
    };
}

it('skips a registered resolver that answers with an empty string', function (): void {
    // Register one resolver that answers empty, then one that answers
    $canonical = new CanonicalUrl;
    $canonical->register(canonicalUrlResolver(''));
    $canonical->register(canonicalUrlResolver('https://www.example.com/resolved'));

    // Expect the second resolver's answer
    expect($canonical->resolve([]))->toBe('https://www.example.com/resolved');
});

it('skips an empty permalink for the current URL', function (): void {
    // Expect the current URL when the permalink is empty
    expect((new CanonicalUrl)->resolve(['permalink' => '', 'current_url' => 'https://www.example.com/current']))->toBe('https://www.example.com/current');
});

it('takes an origin URL wrapped in a field value', function (): void {
    // A localization that opts in to its origin, whose permalink is still augmented
    $context = ['origin' => ['permalink' => new Value('https://www.example.com/origin')], 'canonical_from_origin' => true, 'permalink' => 'https://www.example.com/here'];

    // Expect the origin's URL
    expect((new CanonicalUrl)->resolve($context))->toBe('https://www.example.com/origin');
});

it('accepts only an absolute http or https URL with a host', function (string $url, bool $accepted): void {
    expect(CanonicalUrl::isAbsoluteHttpUrl($url))->toBe($accepted);
})->with([
    'http' => ['http://www.example.com/page', true],
    'https in capitals' => ['HTTPS://www.example.com/page', true],
    'a space in the host' => ['http://www.example .com/page', false],
    'another scheme' => ['ftp://www.example.com/file', false],
    'relative' => ['/page', false],
]);

it('falls back to the default field when the configured one is empty or not a string', function (mixed $field): void {
    // Configure the override field, and store an override in the default one
    config(['aether-seo.canonical.override_field' => $field]);

    // Expect the override from the default field
    expect((new CanonicalUrl)->resolve(['robots_canonical_meta' => 'https://www.example.com/override', 'permalink' => 'https://www.example.com/here']))
        ->toBe('https://www.example.com/override');
})->with([
    'empty' => [''],
    'a number' => [5],
]);
