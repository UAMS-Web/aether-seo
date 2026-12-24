<?php

declare(strict_types=1);

use Statamic\Entries\Entry;
use UAMSWeb\Aether\Seo\Sitemaps\SitemapInclusion;

/**
 * The status gate's predicate and the route gate's URI check, with no Statamic booted.
 *
 * Ported from the host's sitemap inclusion predicate tests. Each case pins one
 * excluding branch, the strict comparisons, the gate winning over the toggle, or
 * the default that includes.
 */
it('includes a public, unprotected entry', function (mixed $editorsOnly, mixed $password): void {
    expect(SitemapInclusion::shouldInclude($editorsOnly, $password, null))->toBeTrue();
})->with([
    'switch off, not protected' => [false, false],
    'switch off, protection unset' => [false, null],
    'nothing set' => [null, null],
    'switch as a truthy string' => ['1', false],
]);

it('excludes an Editors Only entry', function (): void {
    expect(SitemapInclusion::shouldInclude(true, false, null))->toBeFalse();
});

it('excludes a password-protected entry', function (mixed $password): void {
    expect(SitemapInclusion::shouldInclude(false, $password, null))->toBeFalse();
})->with([
    'boolean true' => [true],
    'truthy string' => ['1'],
]);

it('excludes an entry whose toggle is explicitly off', function (): void {
    expect(SitemapInclusion::shouldInclude(false, false, false))->toBeFalse();
});

it('includes an entry whose toggle is on or unset', function (mixed $toggle): void {
    expect(SitemapInclusion::shouldInclude(false, false, $toggle))->toBeTrue();
})->with([
    'on' => [true],
    'unset' => [null],
    'falsy but not false' => [0],
]);

it('lets the status checks win over a toggle that is on', function (mixed $editorsOnly, mixed $password): void {
    expect(SitemapInclusion::shouldInclude($editorsOnly, $password, true))->toBeFalse();
})->with([
    'Editors Only' => [true, false],
    'password-protected' => [false, true],
]);

/**
 * An entry whose `value()` reads return the given status values.
 *
 * @param  mixed  $editorsOnly  The `editors_only` value.
 * @param  mixed  $passwordProtected  The `password_protected` value.
 * @param  mixed  $toggle  The `include_in_xml_sitemap` value.
 * @return Entry The mocked entry, whose `get()` reads all return null.
 */
function sitemapInclusionStatusEntry(mixed $editorsOnly, mixed $passwordProtected, mixed $toggle): Entry
{
    // Stub each value() read, and leave every get() read unset as a localization's own data is
    $entry = Mockery::mock(Entry::class);
    $entry->shouldReceive('get')->andReturnNull();
    $entry->shouldReceive('value')->with('editors_only')->andReturn($editorsOnly);
    $entry->shouldReceive('value')->with('password_protected')->andReturn($passwordProtected);
    $entry->shouldReceive('value')->with(SitemapInclusion::EDITOR_TOGGLE_HANDLE)->andReturn($toggle);
    if (! $entry instanceof Entry) {
        throw new RuntimeException('The entry was not mocked.');
    }

    return $entry;
}

it('reads the status gate through value(), so a localization inherits its origin', function (): void {
    // get() is unset while value() inherits the origin's Editors Only switch
    expect(SitemapInclusion::statusGate(sitemapInclusionStatusEntry(true, null, null)))->toBeFalse();
});

it('passes each status value to the predicate in its place', function (): void {
    // Only the toggle is off, so a swapped argument would include the entry
    expect(SitemapInclusion::statusGate(sitemapInclusionStatusEntry(null, null, false)))->toBeFalse()
        ->and(SitemapInclusion::statusGate(sitemapInclusionStatusEntry(null, null, null)))->toBeTrue();
});

it('treats only a non-empty indexed URI as routed', function (?string $uri, bool $routed): void {
    expect(SitemapInclusion::isRouted($uri))->toBe($routed);
})->with([
    'a URI' => ['/news/topic', true],
    'the root' => ['/', true],
    'no URI' => [null, false],
    'an empty URI' => ['', false],
]);
