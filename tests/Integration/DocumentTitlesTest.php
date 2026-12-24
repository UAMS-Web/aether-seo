<?php

declare(strict_types=1);

use Statamic\Contracts\Entries\CollectionRepository;
use Statamic\Entries\Entry as StatamicEntry;
use Statamic\Facades\Antlers;
use Statamic\Facades\Collection;
use Statamic\Facades\Entry;
use UAMSWeb\Aether\Seo\Titles\DocumentTitles;
use UAMSWeb\Aether\Seo\Titles\TitleOrdinals;

/**
 * The document title registry and the ordinal service a registered formula calls.
 *
 * The formulas here are stand-ins: `Name | Group | Brand`, where entries that
 * share a name and a group compose the same title. The site's provider and
 * location formulas register the same way from the clinical code.
 *
 * @command  vendor/bin/pest tests/Integration/DocumentTitlesTest.php
 */
beforeEach(function (): void {
    // Keep this test's collections and entries in a directory of its own
    $this->useTemporaryContent();

    // Two routed collections, one with a formula and one without
    foreach (['people', 'pages'] as $handle) {
        $collection = Collection::make($handle);
        $collection->routes('/'.$handle.'/{slug}');
        $collection->save();
    }
});

/**
 * Save an entry in a collection.
 *
 * @param  string  $collection  The collection handle.
 * @param  string  $id  The entry id, which also orders ordinals.
 * @param  array<string, mixed>  $data  The entry data.
 * @return StatamicEntry The saved entry.
 */
function documentTitlesEntry(string $collection, string $id, array $data): StatamicEntry
{
    // Make and save the entry
    $entry = Entry::make();
    if (! $entry instanceof StatamicEntry) {
        throw new RuntimeException('The entry was not made.');
    }

    $entry->id($id);
    $entry->collection($collection);
    $entry->slug($id);
    $entry->data($data);
    $entry->save();

    return $entry;
}

/**
 * The stand-in composed title: name, group and brand, empty segments dropped.
 *
 * @param  StatamicEntry  $entry  The entry.
 * @return string The composed title, without an ordinal.
 */
function documentTitlesCompose(StatamicEntry $entry): string
{
    // Join the stored name and group with the brand
    $segments = [$entry->get('title'), $entry->get('group'), 'UAMS Health'];

    return implode(' | ', array_filter($segments, static fn (mixed $segment): bool => is_string($segment) && $segment !== ''));
}

/**
 * Register the stand-in formula for `people`, made unique through the ordinal service.
 */
function documentTitlesRegister(): void
{
    // Register a formula that composes and then disambiguates
    app(DocumentTitles::class)->register('people', static fn (StatamicEntry $entry): string => app(TitleOrdinals::class)
        ->unique($entry, documentTitlesCompose($entry), documentTitlesCompose(...)));
}

it('exposes a registered formula as the collection document_title computed', function (): void {
    // Register after boot, and save an entry in each collection
    documentTitlesRegister();
    $person = documentTitlesEntry('people', 'p1', ['title' => 'Jane Smith, MD', 'group' => 'Surgery']);
    $page = documentTitlesEntry('pages', 'g1', ['title' => 'About']);

    // Expect the computed title on the registered collection only
    expect($person->value('document_title'))->toBe('Jane Smith, MD | Surgery | UAMS Health')
        ->and($page->value('document_title'))->toBeNull()
        ->and(app(DocumentTitles::class)->all())->toHaveKey('people');
});

it('renders the computed title, or the stored title, through the title partial', function (): void {
    // A person with a formula, and a page without one
    documentTitlesRegister();
    $person = documentTitlesEntry('people', 'p1', ['title' => 'Jane <b>Smith</b>', 'group' => 'Surgery']);
    $page = documentTitlesEntry('pages', 'g1', ['title' => 'About & Contact']);

    $render = static function (StatamicEntry $entry): string {
        $context = $entry->toAugmentedArray();

        return trim((string) Antlers::parse('{{ partial:aether-seo::title }}', is_array($context) ? $context : [], true));
    };

    // Expect the computed title for the person and the stored one for the page, both escaped
    expect($render($person))->toBe('<title>Jane Smith | Surgery | UAMS Health</title>')
        ->and($render($page))->toBe('<title>About &amp; Contact</title>');
});

it('applies formulas registered before boot once the registry applies them', function (): void {
    // A fresh registry that has not applied yet, with one formula recorded
    $registry = new DocumentTitles;
    $registry->register('pages', static fn (StatamicEntry $entry): string => 'Early title');

    $before = Collection::getComputedCallbacks('pages')->has('document_title');

    // Apply, as the provider does once the application has booted
    $registry->apply();
    $page = documentTitlesEntry('pages', 'g1', ['title' => 'About']);

    // Expect no computed field before applying, despite the lookup filling the cache, and the formula after
    expect($before)->toBeFalse()
        ->and($page->value('document_title'))->toBe('Early title');
});

it('gives colliding entries deterministic ordinals by id', function (): void {
    // Three entries composing the same title, saved out of id order
    documentTitlesRegister();
    $c = documentTitlesEntry('people', 'id-c', ['title' => 'John Smith, MD', 'group' => 'Surgery']);
    $a = documentTitlesEntry('people', 'id-a', ['title' => 'John Smith, MD', 'group' => 'Surgery']);
    $b = documentTitlesEntry('people', 'id-b', ['title' => 'John Smith, MD', 'group' => 'Surgery']);

    // Expect the lowest id plain and the others numbered in id order, the same however often asked
    expect($a->value('document_title'))->toBe('John Smith, MD | Surgery | UAMS Health')
        ->and($b->value('document_title'))->toBe('John Smith, MD | Surgery | UAMS Health (2)')
        ->and($c->value('document_title'))->toBe('John Smith, MD | Surgery | UAMS Health (3)')
        ->and($c->value('document_title'))->toBe('John Smith, MD | Surgery | UAMS Health (3)');
});

it('leaves same-named entries alone when their composed titles differ', function (): void {
    // Two entries with one name and different groups
    documentTitlesRegister();
    $a = documentTitlesEntry('people', 'id-a', ['title' => 'John Smith, MD', 'group' => 'Surgery']);
    $b = documentTitlesEntry('people', 'id-b', ['title' => 'John Smith, MD', 'group' => 'Oncology']);

    // Expect no ordinal on either
    expect($a->value('document_title'))->toBe('John Smith, MD | Surgery | UAMS Health')
        ->and($b->value('document_title'))->toBe('John Smith, MD | Oncology | UAMS Health');
});

it('compares only within the collection, and leaves an untitled entry alone', function (): void {
    // The same title in another collection, and an entry with no stored title
    documentTitlesRegister();
    $person = documentTitlesEntry('people', 'id-b', ['title' => 'About', 'group' => '']);
    documentTitlesEntry('pages', 'id-a', ['title' => 'About', 'group' => '']);
    $untitled = documentTitlesEntry('people', 'id-c', ['title' => '', 'group' => 'Surgery']);

    // Expect no ordinal from the other collection, and the composed title for the untitled entry
    expect($person->value('document_title'))->toBe('About | UAMS Health')
        ->and($untitled->value('document_title'))->toBe('Surgery | UAMS Health')
        ->and(app(TitleOrdinals::class)->entriesWithExactTitle($person, 'About'))->toHaveCount(0);
});

it('drops the cached callbacks under a Collection repository subclass', function (): void {
    // Swap in a subclass of the Stache repository, as the Eloquent driver does
    app()->singleton(CollectionRepository::class, static fn (): Statamic\Stache\Repositories\CollectionRepository => new class(app('stache')) extends Statamic\Stache\Repositories\CollectionRepository {});
    Collection::clearResolvedInstance(CollectionRepository::class);

    // Fill the cache with no formula for `pages`, then register one
    expect(Collection::getComputedCallbacks('pages')->has('document_title'))->toBeFalse();
    app(DocumentTitles::class)->register('pages', static fn (StatamicEntry $entry): string => 'Late title');

    expect(documentTitlesEntry('pages', 'g-late', ['title' => 'About'])->value('document_title'))->toBe('Late title');
});
