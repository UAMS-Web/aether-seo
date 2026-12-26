<?php

declare(strict_types=1);

use Statamic\Assets\Asset;
use Statamic\Facades\Collection;
use Statamic\Fields\Value;
use UAMSWeb\Aether\Seo\Tags\AetherSeo;

/**
 * The `aether_seo` tag against the value shapes a real entry context holds:
 * augmented `Value` wrappers, asset objects and collection objects, which the
 * partial tests feed as plain arrays.
 *
 * @command  vendor/bin/pest tests/Integration/AetherSeoTagTest.php
 */

/**
 * The tag, with the given context.
 *
 * @param  array<string, mixed>  $context  The Antlers context.
 * @return AetherSeo The tag, ready to call.
 */
function aetherSeoTag(array $context): AetherSeo
{
    // Build the tag with the context and no parameters
    $tag = new AetherSeo;
    $tag->setContext($context);
    $tag->setParameters([]);

    return $tag;
}

it('is registered under the aether_seo handle', function (): void {
    // Expect Statamic to resolve the handle to the tag class
    expect(app('statamic.tags')->get('aether_seo'))->toBe(AetherSeo::class);
});

it('unwraps a field Value and skips an empty one', function (): void {
    // An empty excerpt and a set biography, both wrapped as augmented values
    $tag = aetherSeoTag(['excerpt' => new Value(''), 'bio_short' => new Value('Wrapped biography.')]);

    // Expect the first set value, unwrapped
    expect($tag->description())->toBe('Wrapped biography.');
});

it('skips an empty array and returns an empty string when nothing is set', function (): void {
    // Every source empty, one of them an empty list
    $tag = aetherSeoTag(['excerpt' => [], 'bio_short' => null]);

    // Expect no description
    expect($tag->description())->toBe('');
});

it('returns a rich-text value as stored, for the partial to drop', function (): void {
    // A rich-text excerpt ahead of a plain biography
    $document = [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Rich.']]]];
    $tag = aetherSeoTag(['excerpt' => $document, 'bio_short' => 'Plain.']);

    // Expect the rich-text value, not the next field
    expect($tag->description())->toBe($document);
});

it('reads the id from an asset object and from an id string', function (): void {
    // An asset object as the context holds one, and a bare id further down the chain
    $asset = Mockery::mock(Asset::class);
    $asset->shouldReceive('id')->andReturn('images::social.jpg');

    // Expect the id from each shape
    expect(aetherSeoTag(['featured_image_16_9' => new Value($asset)])->image())->toBe('images::social.jpg')
        ->and(aetherSeoTag(['spotlight_featured_image' => 'images::spot.jpg'])->image())->toBe('images::spot.jpg')
        ->and(aetherSeoTag(['featured_image' => ['url' => '/no-id.jpg']])->image())->toBe('')
        ->and(aetherSeoTag([])->image())->toBe('');
});

it('reads the keywords for a collection object and Value-wrapped rows', function (): void {
    // A collection object and rows whose keyword values are augmented
    $collection = Collection::make('clinical_expertise');
    $rows = new Value([['text' => new Value('Heart')], ['text' => new Value('')], ['other' => 'x'], 'not a row']);

    // Expect only the set keywords
    expect(aetherSeoTag(['collection' => $collection, 'alternate_name' => $rows])->keywords())->toBe(['Heart']);
});

it('returns no keywords when the config entry or the field is unusable', function (): void {
    // A listed collection whose field is not a list, and a malformed config entry
    $listed = aetherSeoTag(['collection' => ['handle' => 'clinical_expertise'], 'alternate_name' => 'not rows'])->keywords();
    config(['aether-seo.head.keywords' => ['pages' => 'alternate_name']]);
    $malformed = aetherSeoTag(['collection' => ['handle' => 'pages'], 'alternate_name' => [['text' => 'x']]])->keywords();

    // Expect no keywords from either
    expect($listed)->toBe([])
        ->and($malformed)->toBe([]);
});

it('ignores a chain that is not a list of field handles', function (): void {
    // A chain that is not a list, and one with a non-string entry
    config(['aether-seo.head.description' => 'excerpt']);
    $notList = aetherSeoTag(['excerpt' => 'Set.'])->description();
    config(['aether-seo.head.description' => [42, 'excerpt']]);
    $mixed = aetherSeoTag(['excerpt' => 'Set.'])->description();

    // Expect nothing from the first and the handle's value from the second
    expect($notList)->toBe('')
        ->and($mixed)->toBe('Set.');
});

it('returns no keywords when the config entry names no field or no key', function (array $source): void {
    // A config entry missing one of its two names, and a context that would answer for the missing one
    config(['aether-seo.head.keywords' => ['pages' => $source]]);
    $rows = [['text' => 'Heart', '' => 'Lung']];

    // Expect no keywords
    expect(aetherSeoTag(['collection' => ['handle' => 'pages'], 'alternate_name' => $rows, '' => $rows])->keywords())->toBe([]);
})->with([
    'no field' => [['key' => 'text']],
    'no key' => [['field' => 'alternate_name']],
]);

it('reads a keyword from any row that is read by key, and from no other', function (): void {
    // An `ArrayAccess` row beside one without the key, and rows that cannot be read by key
    $rows = [new ArrayObject(['text' => 'Heart']), new ArrayObject([]), (object) ['text' => 'Lung'], 42, null];

    // Expect only the readable row's keyword
    expect(aetherSeoTag(['collection' => ['handle' => 'clinical_expertise'], 'alternate_name' => $rows])->keywords())->toBe(['Heart']);
});

it('drops a keyword that is an empty collection', function (): void {
    // Rows whose first keyword is an empty collection
    $rows = [['text' => collect()], ['text' => 'Heart']];

    // Expect only the set keyword
    expect(aetherSeoTag(['collection' => ['handle' => 'clinical_expertise'], 'alternate_name' => $rows])->keywords())->toBe(['Heart']);
});
