<?php

declare(strict_types=1);

use Statamic\Facades\Antlers;

/**
 * The `aether-seo::seo_meta` partial: the meta description and the Open Graph and
 * Twitter card tags, ported from the UAMS site's `_seo_meta.antlers.html`.
 *
 * `tests/Fixtures/Host/_seo_meta.antlers.html` is the site's partial as it stood at
 * `UAMS-Web/uams-statamic` `fa743183b`, kept so the add-on's output can be compared
 * with it byte for byte. Only its Antlers comments, which render nothing, were
 * edited: each em dash became a colon.
 *
 * Rendered trusted, as a layout renders it: the user-content sandbox blocks tags
 * such as `{{ glide }}` outright.
 *
 * @command  vendor/bin/pest tests/Integration/SeoMetaPartialTest.php
 */

/**
 * Render a partial file with the given context, trusted.
 *
 * @param  string  $path  The partial's path, relative to the repository root.
 * @param  array<array-key, mixed>  $context  The Antlers context.
 * @return string The rendered output.
 */
function seoMetaRenderFile(string $path, array $context): string
{
    // Parse the file's template against the context
    return (string) Antlers::parse((string) file_get_contents(dirname(__DIR__, 2).'/'.$path), $context, true);
}

/**
 * Render the add-on's partial with the given context.
 *
 * @param  array<array-key, mixed>  $context  The Antlers context.
 * @return string The rendered output.
 */
function seoMetaRender(array $context): string
{
    // Render the add-on's partial
    return seoMetaRenderFile('resources/views/seo_meta.antlers.html', $context);
}

/**
 * A rich-text value, as some entries stored a short biography.
 *
 * @return list<array<string, mixed>> A one-paragraph Bard document.
 */
function seoMetaBardDocument(): array
{
    return [[
        'type' => 'paragraph',
        'attrs' => ['id' => null],
        'content' => [['type' => 'text', 'text' => 'Leads internal communications.']],
    ]];
}

it('renders the same bytes as the site partial for the same context', function (array $context): void {
    // Render both partials against one context
    $site = seoMetaRenderFile('tests/Fixtures/Host/_seo_meta.antlers.html', $context);
    $addon = seoMetaRender($context);

    // Expect identical output, and output that is not empty
    expect($addon)->toBe($site)
        ->and($addon)->toContain('og:site_name');
})->with([
    'excerpt' => [['excerpt' => 'A concise page summary.', 'title' => 'Page', 'site' => ['name' => 'UAMS'], 'permalink' => 'https://x.test/p']],
    'bio_short' => [['bio_short' => 'Cardiologist.', 'title' => 'Dr. Example', 'site' => ['name' => 'UAMS'], 'permalink' => 'https://x.test/people/e']],
    'spotlight' => [['spotlight_auto_excerpt' => 'Spotlight summary.', 'title' => 'Spotlight', 'site' => ['name' => 'UAMS'], 'permalink' => '/r/s']],
    'no summary' => [['title' => 'Page', 'site' => ['name' => 'UAMS'], 'current_url' => 'https://x.test/c']],
    'markup and entities' => [['excerpt' => '<b>Bold</b> & "quoted"', 'title' => 'A & B', 'site' => ['name' => 'UAMS & Co'], 'permalink' => '/p']],
    'rich-text description' => [['bio_short' => seoMetaBardDocument(), 'title' => 'Person', 'site' => ['name' => 'UAMS'], 'permalink' => '/p']],
    'rich-text title' => [['title' => seoMetaBardDocument(), 'excerpt' => 'Summary.', 'site' => ['name' => 'UAMS'], 'permalink' => '/p']],
    'keywords' => [[
        'collection' => ['handle' => 'clinical_expertise'],
        'alternate_name' => [['text' => 'Heart, care'], ['text' => ''], ['text' => '<i>Cardiology</i>']],
        'title' => 'Cardiology', 'site' => ['name' => 'UAMS'], 'permalink' => '/e',
    ]],
    'keywords elsewhere' => [[
        'collection' => ['handle' => 'pages'],
        'alternate_name' => [['text' => 'Ignored']],
        'title' => 'Page', 'site' => ['name' => 'UAMS'], 'permalink' => '/p',
    ]],
]);

it('emits the meta description and the Open Graph and Twitter descriptions from the excerpt', function (): void {
    // Render with an excerpt
    $html = seoMetaRender(['excerpt' => 'A concise page summary.', 'title' => 'Page', 'site' => ['name' => 'UAMS'], 'permalink' => 'https://x.test/p']);

    // Expect all three description tags
    expect($html)
        ->toContain('<meta name="description" content="A concise page summary.">')
        ->toContain('<meta property="og:description" content="A concise page summary.">')
        ->toContain('<meta name="twitter:description" content="A concise page summary.">');
});

it('ignores the retired meta_description field', function (): void {
    // Render with only the retired field
    $html = seoMetaRender(['meta_description' => 'Stale.', 'title' => 'Page', 'site' => ['name' => 'UAMS'], 'permalink' => '/p']);

    // Expect no description
    expect($html)->not->toContain('<meta name="description"');
});

it('falls back to bio_short, then the spotlight excerpt, and prefers the excerpt', function (): void {
    // Render each step of the default chain
    $bio = seoMetaRender(['bio_short' => 'Cardiologist.', 'title' => 'Dr.', 'site' => ['name' => 'UAMS']]);
    $spotlight = seoMetaRender(['spotlight_auto_excerpt' => 'Auto.', 'title' => 'S', 'site' => ['name' => 'UAMS']]);
    $both = seoMetaRender(['excerpt' => 'Canonical.', 'bio_short' => 'Loses.', 'title' => 'P', 'site' => ['name' => 'UAMS']]);

    // Expect each source in turn, and the excerpt first
    expect($bio)->toContain('<meta name="description" content="Cardiologist.">')
        ->and($spotlight)->toContain('<meta name="description" content="Auto.">')
        ->and($both)->toContain('<meta name="description" content="Canonical.">');
});

it('omits the description but keeps the core Open Graph tags when no summary exists', function (): void {
    // Render with no summary source
    $html = seoMetaRender(['title' => 'Page', 'site' => ['name' => 'UAMS'], 'permalink' => 'https://x.test/p']);

    // Expect the core tags and nothing the layout owns
    expect($html)
        ->not->toContain('<meta name="description"')
        ->toContain('<meta property="og:title" content="Page">')
        ->toContain('<meta property="og:type" content="website">')
        ->toContain('<meta property="og:url" content="https://x.test/p">')
        ->toContain('<meta property="og:site_name" content="UAMS">')
        ->not->toContain('<title>');
});

it('strips tags and encodes entities so the description cannot leave its attribute', function (): void {
    // Render a description carrying markup and quotes
    $html = seoMetaRender(['excerpt' => '<b>Bold</b> & "quoted"', 'title' => 'Page', 'site' => ['name' => 'UAMS'], 'permalink' => '/p']);

    // Expect the markup gone and the rest encoded
    expect($html)->toContain('Bold &amp; &quot;quoted&quot;')
        ->not->toContain('<b>Bold');
});

it('omits the social image and downgrades the Twitter card when no image exists', function (): void {
    // Render with no image source
    $html = seoMetaRender(['title' => 'Page', 'site' => ['name' => 'UAMS'], 'permalink' => '/p']);

    // Expect no image tags and the small card
    expect($html)->not->toContain('property="og:image"')
        ->not->toContain('name="twitter:image"')
        ->toContain('<meta name="twitter:card" content="summary">');
});

it('omits the description tags when the description is rich text', function (): void {
    // Render with a rich-text biography
    $html = seoMetaRender(['title' => 'Person', 'bio_short' => seoMetaBardDocument()]);

    // Expect no description, and the rest of the card
    expect($html)->not->toContain('name="description"')
        ->not->toContain('og:description')
        ->toContain('og:title');
});

it('still emits a plain-text description', function (): void {
    // Render with a plain biography
    $html = seoMetaRender(['title' => 'Person', 'bio_short' => 'Leads the web team.']);

    // Expect the description
    expect($html)->toContain('<meta name="description" content="Leads the web team.">');
});

it('falls back to the site name when the title is rich text', function (): void {
    // Render with a rich-text title
    $html = seoMetaRender(['title' => seoMetaBardDocument(), 'site' => ['name' => 'UAMS']]);

    // Expect the site name as the title
    expect($html)->toContain('<meta property="og:title" content="UAMS">')
        ->toContain('<meta name="twitter:title" content="UAMS">');
});

it('shares under the document title when the entry has one', function (): void {
    // Render an entry whose document title differs from its heading
    $html = seoMetaRender(['title' => 'Cardiology', 'document_title' => 'Cardiology: Conditions', 'site' => ['name' => 'UAMS']]);

    // Expect both social titles to use the document title
    expect($html)->toContain('<meta property="og:title" content="Cardiology: Conditions">')
        ->toContain('<meta name="twitter:title" content="Cardiology: Conditions">')
        ->not->toContain('content="Cardiology">');
});

it('shares under the title when the document title is empty or not text', function (mixed $documentTitle): void {
    // Render an entry whose document title cannot be used
    $html = seoMetaRender(['title' => 'Cardiology', 'document_title' => $documentTitle, 'site' => ['name' => 'UAMS']]);

    // Expect the heading, as before
    expect($html)->toContain('<meta property="og:title" content="Cardiology">')
        ->toContain('<meta name="twitter:title" content="Cardiology">');
})->with([
    'an empty string' => [''],
    'null' => [null],
    'rich text' => [seoMetaBardDocument()],
]);

it('strips tags and encodes entities in the document title', function (): void {
    // Render a document title carrying markup and quotes
    $html = seoMetaRender(['title' => 'Page', 'document_title' => '<b>A</b> & "B"', 'site' => ['name' => 'UAMS']]);

    // Expect the markup gone and the rest encoded
    expect($html)->toContain('<meta property="og:title" content="A &amp; &quot;B&quot;">');
});

it('reads the description from the fields the config names', function (): void {
    // Name a site's own description field
    config(['aether-seo.head.description' => ['summary']]);

    // Render with the configured field and a default one
    $html = seoMetaRender(['summary' => 'From summary.', 'excerpt' => 'From excerpt.', 'title' => 'P', 'site' => ['name' => 'UAMS']]);

    // Expect the configured field to feed the tag, and the default not to
    expect($html)->toContain('<meta name="description" content="From summary.">')
        ->not->toContain('From excerpt.');
});

it('emits the keywords tag only for a collection the config lists', function (): void {
    // A context in the listed collection, and the same content elsewhere
    $rows = [['text' => 'Heart, care'], ['text' => ''], ['text' => 'Cardiology']];
    $listed = seoMetaRender(['collection' => ['handle' => 'clinical_expertise'], 'alternate_name' => $rows, 'title' => 'C', 'site' => ['name' => 'UAMS']]);
    $other = seoMetaRender(['collection' => ['handle' => 'pages'], 'alternate_name' => $rows, 'title' => 'C', 'site' => ['name' => 'UAMS']]);

    // Expect the keywords, commas removed from each, only for the listed collection
    expect($listed)->toContain('<meta name="keywords" content="Heart care, Cardiology">')
        ->and($other)->not->toContain('name="keywords"');
});

it('emits the keywords tag for a collection added to the config', function (): void {
    // List another collection, reading a different field and key
    config(['aether-seo.head.keywords' => ['pages' => ['field' => 'tags', 'key' => 'name']]]);

    // Render a page and an expertise entry
    $page = seoMetaRender(['collection' => ['handle' => 'pages'], 'tags' => [['name' => 'One'], ['name' => 'Two']], 'title' => 'P', 'site' => ['name' => 'UAMS']]);
    $expertise = seoMetaRender(['collection' => ['handle' => 'clinical_expertise'], 'alternate_name' => [['text' => 'Gone']], 'title' => 'C', 'site' => ['name' => 'UAMS']]);

    // Expect keywords from the configured field, and none for the collection no longer listed
    expect($page)->toContain('<meta name="keywords" content="One, Two">')
        ->and($expertise)->not->toContain('name="keywords"');
});

it('resolves through the partial tag under the add-on namespace', function (): void {
    // Render through the partial tag, as a layout includes it
    $html = (string) Antlers::parse('{{ partial:aether-seo::seo_meta }}', ['excerpt' => 'Summary.', 'title' => 'P', 'site' => ['name' => 'UAMS']], true);

    // Expect the partial's output
    expect($html)->toContain('<meta name="description" content="Summary.">');
});
