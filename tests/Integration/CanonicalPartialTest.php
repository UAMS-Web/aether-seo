<?php

declare(strict_types=1);

use Statamic\Entries\Entry as StatamicEntry;
use Statamic\Facades\Antlers;
use Statamic\Facades\Collection;
use Statamic\Facades\Entry;
use Statamic\Fields\Value;
use UAMSWeb\Aether\Seo\Canonical\CanonicalResolver;
use UAMSWeb\Aether\Seo\Canonical\CanonicalUrl;
use UAMSWeb\Aether\Seo\Tags\AetherCanonical;

/**
 * The `aether-seo::canonical` partial and the resolver chain behind it, ported
 * from the UAMS site's `_canonical.antlers.html` tests with cases added for the
 * stored `robots_canonical_meta` override and the registration point.
 *
 * The syndicated-resource cases register a resolver the way the clinical add-on
 * is expected to, since its fields live there.
 *
 * @command  vendor/bin/pest tests/Integration/CanonicalPartialTest.php
 */

/**
 * Render the add-on's canonical partial with the given context, trusted.
 *
 * @param  array<array-key, mixed>  $context  The Antlers context.
 * @return string The rendered output, trimmed.
 */
function canonicalRender(array $context): string
{
    // Parse the partial against the context
    return trim((string) Antlers::parse((string) file_get_contents(dirname(__DIR__, 2).'/resources/views/canonical.antlers.html'), $context, true));
}

/**
 * Register the syndicated-resource rule the site partial carried: the source URL
 * when the syndication toggle is on and a URL is set.
 */
function canonicalRegisterSyndication(): void
{
    // Register a resolver reading the syndication toggle and URL
    app(CanonicalUrl::class)->register(new class implements CanonicalResolver
    {
        public function resolve(array $context): ?string
        {
            $url = CanonicalUrl::value($context, 'syndication_url');

            return CanonicalUrl::value($context, 'syndication_query') && is_string($url) && $url !== '' ? $url : null;
        }
    });
}

it('points the canonical at the stored override ahead of every other source', function (): void {
    // An override alongside a registered source, an opted-in origin and a permalink
    canonicalRegisterSyndication();
    $html = canonicalRender([
        'robots_canonical_meta' => 'https://www.uams.edu/hand-set',
        'syndication_query' => true,
        'syndication_url' => 'https://www.cancer.gov/types/breast',
        'origin' => ['permalink' => 'https://x.test/origin'],
        'canonical_from_origin' => true,
        'permalink' => 'https://x.test/self',
    ]);

    // Expect the override
    expect($html)->toBe('<link rel="canonical" href="https://www.uams.edu/hand-set">');
});

it('ignores an override that is not an absolute http(s) URL', function (mixed $override): void {
    // An unusable override next to a permalink
    $html = canonicalRender(['robots_canonical_meta' => $override, 'permalink' => 'https://x.test/self']);

    // Expect the next source
    expect($html)->toBe('<link rel="canonical" href="https://x.test/self">');
})->with([
    'relative path' => ['/about'],
    'no scheme' => ['www.uams.edu/about'],
    'javascript scheme' => ['javascript:alert(1)'],
    'ftp scheme' => ['ftp://files.uams.edu/a'],
    'scheme with no host' => ['https:///about'],
    'empty' => [''],
    'not a string' => [['https://www.uams.edu/']],
]);

it('reads the override through a field Value and trims it', function (): void {
    // An augmented override with surrounding whitespace
    $html = canonicalRender(['robots_canonical_meta' => new Value('  https://www.uams.edu/a  '), 'permalink' => 'https://x.test/self']);

    // Expect the trimmed override
    expect($html)->toBe('<link rel="canonical" href="https://www.uams.edu/a">');
});

it('reads the override from the field the config names', function (): void {
    // Name another override field
    config(['aether-seo.canonical.override_field' => 'canonical_override']);

    // Render with the configured field and the default one
    $html = canonicalRender(['canonical_override' => 'https://www.uams.edu/b', 'robots_canonical_meta' => 'https://www.uams.edu/a']);

    // Expect the configured field
    expect($html)->toBe('<link rel="canonical" href="https://www.uams.edu/b">');
});

it('entity-escapes an override that tries to break out of the href', function (): void {
    // A valid URL carrying an attribute breakout
    $html = canonicalRender(['robots_canonical_meta' => 'https://evil.test/a?"><script>alert(1)</script>', 'permalink' => 'https://x.test/self']);

    // Expect the breakout escaped, or the override ignored, never raw
    expect($html)->not->toContain('<script>')
        ->not->toContain('"><');
});

it('points the canonical at a registered source ahead of the origin and the permalink', function (): void {
    // A syndicated resource with an opted-in origin
    canonicalRegisterSyndication();
    $html = canonicalRender([
        'syndication_query' => true,
        'syndication_url' => 'https://www.cancer.gov/types/breast',
        'origin' => ['permalink' => 'https://x.test/origin'],
        'canonical_from_origin' => true,
        'permalink' => 'https://x.test/self',
    ]);

    // Expect the registered source
    expect($html)->toBe('<link rel="canonical" href="https://www.cancer.gov/types/breast">');
});

it('stays self-canonical when the registered source gives no URL', function (): void {
    // Syndication on with the URL cleared, and off with a stale URL
    canonicalRegisterSyndication();
    $cleared = canonicalRender(['syndication_query' => true, 'syndication_url' => null, 'permalink' => 'https://x.test/self']);
    $off = canonicalRender(['syndication_query' => false, 'syndication_url' => 'https://www.cancer.gov/types/breast', 'permalink' => 'https://x.test/self']);

    // Expect the permalink both times
    expect($cleared)->toBe('<link rel="canonical" href="https://x.test/self">')
        ->and($off)->toBe('<link rel="canonical" href="https://x.test/self">');
});

it('runs registered sources in registration order', function (): void {
    // Two sources that both give a URL
    $first = new class implements CanonicalResolver
    {
        public function resolve(array $context): string
        {
            return 'https://first.test/';
        }
    };
    $second = new class implements CanonicalResolver
    {
        public function resolve(array $context): string
        {
            return 'https://second.test/';
        }
    };
    app(CanonicalUrl::class)->register($first);
    app(CanonicalUrl::class)->register($second);

    // Expect the first registered
    expect(canonicalRender(['permalink' => 'https://x.test/self']))->toBe('<link rel="canonical" href="https://first.test/">');
});

it('entity-escapes a registered source URL that tries to break out of the href', function (): void {
    // An editor-entered syndication URL carrying an attribute breakout
    canonicalRegisterSyndication();
    $html = canonicalRender(['syndication_query' => true, 'syndication_url' => 'https://evil.test/"><script>alert(1)</script>', 'permalink' => 'https://x.test/self']);

    // Expect it escaped
    expect($html)->not->toContain('<script>')
        ->toContain('&quot;&gt;&lt;script&gt;');
});

it('points the canonical at the origin when a localization opts in, and is self-canonical when it does not', function (): void {
    // A localization with the toggle on, and one with it off
    $on = canonicalRender(['origin' => ['permalink' => 'https://x.test/origin'], 'canonical_from_origin' => true, 'permalink' => 'https://x.test/self']);
    $off = canonicalRender(['origin' => ['permalink' => 'https://x.test/origin'], 'canonical_from_origin' => false, 'permalink' => 'https://x.test/self']);

    // Expect the origin, then self
    expect($on)->toBe('<link rel="canonical" href="https://x.test/origin">')
        ->and($off)->toBe('<link rel="canonical" href="https://x.test/self">');
});

it('reads the origin URL from an origin entry object', function (): void {
    // A real origin entry, saved to this test's own content directory, and a localization context pointing at it
    $this->useTemporaryContent();
    $collection = Collection::make('pages');
    $collection->routes('/{slug}');
    $collection->save();

    $origin = Entry::make();
    if (! $origin instanceof StatamicEntry) {
        throw new RuntimeException('The origin entry was not made.');
    }

    $origin->collection('pages');
    $origin->slug('origin-page');
    $origin->save();

    $url = $origin->absoluteUrl();
    if (! is_string($url)) {
        throw new RuntimeException('The origin entry has no URL.');
    }

    $html = canonicalRender(['origin' => new Value($origin), 'canonical_from_origin' => new Value(true), 'permalink' => 'https://x.test/self']);

    // Expect the origin's absolute URL
    expect($html)->toBe('<link rel="canonical" href="'.$url.'">')
        ->and($url)->toEndWith('/origin-page');
});

it('is self-canonical for an origin entry, and ignores the opt-in with no origin', function (): void {
    // No origin, with and without the toggle
    $plain = canonicalRender(['permalink' => 'https://x.test/self']);
    $optedIn = canonicalRender(['canonical_from_origin' => true, 'permalink' => 'https://x.test/self']);

    // Expect self both times
    expect($plain)->toBe('<link rel="canonical" href="https://x.test/self">')
        ->and($optedIn)->toBe('<link rel="canonical" href="https://x.test/self">');
});

it('reads the origin toggle from the field the config names', function (): void {
    // Name another toggle field
    config(['aether-seo.canonical.origin_toggle' => 'use_origin']);

    // Render with the configured toggle on and the default one off
    $html = canonicalRender(['origin' => ['permalink' => 'https://x.test/origin'], 'use_origin' => true, 'canonical_from_origin' => false, 'permalink' => 'https://x.test/self']);

    // Expect the origin
    expect($html)->toBe('<link rel="canonical" href="https://x.test/origin">');
});

it('falls back to the current URL on a non-entry route, and emits nothing with no URL', function (): void {
    // A listing route, and a context with no URL at all
    $listing = canonicalRender(['current_url' => 'https://x.test/listing']);
    $none = canonicalRender([]);

    // Expect the current URL, then no tag
    expect($listing)->toBe('<link rel="canonical" href="https://x.test/listing">')
        ->and($none)->toBe('');
});

it('resolves through the partial tag under the add-on namespace', function (): void {
    // Render as a layout includes it
    $html = trim((string) Antlers::parse('{{ partial:aether-seo::canonical }}', ['permalink' => 'https://x.test/self'], true));

    // Expect the tag
    expect($html)->toBe('<link rel="canonical" href="https://x.test/self">');
});

it('registers the aether_canonical tag and shares one chain across the app', function (): void {
    // Expect the handle to resolve to the tag class, and the service to be a singleton
    expect(app('statamic.tags')->get('aether_canonical'))->toBe(AetherCanonical::class)
        ->and(app(CanonicalUrl::class))->toBe(app(CanonicalUrl::class));
});
