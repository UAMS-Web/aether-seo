<?php

declare(strict_types=1);

use Illuminate\Support\Facades\View;
use Statamic\Entries\Entry as StatamicEntry;
use Statamic\Facades\Antlers;
use Statamic\Facades\Collection;
use Statamic\Facades\Entry;
use Statamic\Facades\Site;
use Statamic\Facades\Taxonomy;
use Statamic\Fields\Value;
use Statamic\Sites\Site as StatamicSite;
use UAMSWeb\Aether\Seo\Tags\AetherTitle;

/**
 * The `aether-seo::title` partial and the `aether_title` tag behind it.
 *
 * `tests/Fixtures/Host/views/title_block.antlers.html` is the `<title>` block
 * from the UAMS site's layout, and `taxonomies/_term_heading.antlers.html` the
 * site's term heading partial, both as they stood at `UAMS-Web/uams-statamic`
 * `fa743183b`, with only the em dashes in their Antlers comments, which render
 * nothing, made colons. The add-on's output is compared with them.
 *
 * @command  vendor/bin/pest tests/Integration/TitlePartialTest.php
 */
beforeEach(function (): void {
    // Let the site's block find its term heading partial
    View::addLocation(__DIR__.'/../Fixtures/Host/views');
});

/**
 * Render a template file with the given context, trusted, trimmed.
 *
 * @param  string  $path  The file's path, relative to the repository root.
 * @param  array<array-key, mixed>  $context  The Antlers context.
 * @return string The rendered output, trimmed.
 */
function titleRenderFile(string $path, array $context): string
{
    // Parse the file's template against the context
    return trim((string) Antlers::parse((string) file_get_contents(dirname(__DIR__, 2).'/'.$path), $context, true));
}

/**
 * Render the add-on's title partial with the given context.
 *
 * @param  array<array-key, mixed>  $context  The Antlers context.
 * @return string The `<title>` element.
 */
function titleRender(array $context): string
{
    // Render the add-on's partial
    return titleRenderFile('resources/views/title.antlers.html', $context);
}

it('renders the same title as the site layout for the same context', function (array $context): void {
    // Render the site's block and the add-on's partial against one context
    $site = titleRenderFile('tests/Fixtures/Host/views/title_block.antlers.html', $context);
    $addon = titleRender($context);

    // Expect identical output that is a title element
    expect($addon)->toBe($site)
        ->and($addon)->toStartWith('<title>');
})->with([
    'computed title' => [['document_title' => 'Jane Smith, MD | Surgery | UAMS Health', 'title' => 'Jane Smith, MD', 'site' => ['name' => 'UAMS']]],
    'stored title' => [['title' => 'About UAMS', 'site' => ['name' => 'UAMS']]],
    'site name only' => [['site' => ['name' => 'UAMS Health']]],
    'markup and entities' => [['title' => '<b>Heart</b> & "Vascular" <script>x</script>', 'site' => ['name' => 'UAMS']]],
    'empty title' => [['title' => '', 'site' => ['name' => 'UAMS']]],
    'empty computed title' => [['document_title' => '', 'title' => 'Stored', 'site' => ['name' => 'UAMS']]],
    'false title' => [['title' => false, 'site' => ['name' => 'UAMS']]],
    'zero title' => [['title' => '0', 'site' => ['name' => 'UAMS']]],
    'term in a category' => [['taxonomy' => 'post_categories', 'title' => 'News & <i>Events</i>', 'site' => ['name' => 'UAMS']]],
    'term in a tag' => [['taxonomy' => 'post_tags', 'title' => 'Research', 'site' => ['name' => 'UAMS']]],
    'term in another taxonomy' => [['taxonomy' => 'topics', 'title' => 'Cancer', 'site' => ['name' => 'UAMS']]],
    'category archive collection' => [['collection' => ['handle' => 'post_categories'], 'title' => 'Announcements', 'site' => ['name' => 'UAMS']]],
    'tag archive collection' => [['collection' => ['handle' => 'post_tags'], 'title' => 'Grants', 'site' => ['name' => 'UAMS']]],
    'other collection' => [['collection' => ['handle' => 'pages'], 'title' => 'Contact', 'site' => ['name' => 'UAMS']]],
]);

it('prefers the computed title, then the stored title, then the site name', function (): void {
    // Render each step of the fallback
    $computed = titleRender(['document_title' => 'Composed', 'title' => 'Stored', 'site' => ['name' => 'UAMS']]);
    $stored = titleRender(['title' => 'Stored', 'site' => ['name' => 'UAMS']]);
    $site = titleRender(['site' => ['name' => 'UAMS']]);

    // Expect each in turn
    expect($computed)->toBe('<title>Composed</title>')
        ->and($stored)->toBe('<title>Stored</title>')
        ->and($site)->toBe('<title>UAMS</title>');
});

it('strips tags and encodes entities in an editor-entered title', function (): void {
    // A title carrying markup, quotes and an ampersand
    $html = titleRender(['title' => '<b>Heart</b> & "Vascular"</title><script>x</script>', 'site' => ['name' => 'UAMS']]);

    // Expect the markup gone and the rest encoded
    expect($html)->toBe('<title>Heart &amp; &quot;Vascular&quot;x</title>');
});

it('renders an empty title for a rich-text title rather than failing', function (): void {
    // A title stored as a rich-text document
    $html = titleRender(['title' => [['type' => 'paragraph']], 'site' => ['name' => 'UAMS']]);

    // Expect an empty title element
    expect($html)->toBe('<title></title>');
});

it('reads Value-wrapped titles and a site object', function (): void {
    // Augmented values, as an entry's context holds them, and no site in the context
    $html = titleRender(['document_title' => new Value(null), 'title' => new Value('Wrapped')]);
    $site = titleRender([]);

    // Expect the wrapped title, and the current site's name
    $current = Site::current();
    $name = $current instanceof StatamicSite ? $current->name() : null;
    expect($html)->toBe('<title>Wrapped</title>')
        ->and($site)->toBe('<title>'.(is_string($name) ? $name : '').'</title>')
        ->and($current)->toBeInstanceOf(StatamicSite::class);
});

it('renders a term page and the archive collections as heading plus site name', function (): void {
    // A term page, a category archive entry and a tag archive entry
    $term = titleRender(['taxonomy' => 'post_categories', 'title' => 'Events', 'site' => ['name' => 'UAMS']]);
    $category = titleRender(['collection' => ['handle' => 'post_categories'], 'title' => 'Events', 'site' => ['name' => 'UAMS']]);
    $tag = titleRender(['collection' => ['handle' => 'post_tags'], 'title' => 'Grants', 'site' => ['name' => 'UAMS']]);

    // Expect the descriptive heading and the site name
    expect($term)->toBe('<title>Posts in Category Events | UAMS</title>')
        ->and($category)->toBe('<title>Posts in Category Events | UAMS</title>')
        ->and($tag)->toBe('<title>Posts Tagged with Grants | UAMS</title>');
});

it('reads the taxonomy from a taxonomy object', function (): void {
    // A real taxonomy, as a term page's context holds it
    $taxonomy = Taxonomy::make('post_tags');

    // Expect its phrase
    expect(titleRender(['taxonomy' => $taxonomy, 'title' => 'Grants', 'site' => ['name' => 'UAMS']]))
        ->toBe('<title>Posts Tagged with Grants | UAMS</title>');
});

it('uses the configured phrases, archive collections, separator and heading view', function (): void {
    // Configure another phrase, archive collection and separator
    config([
        'aether-seo.titles.term_headings' => ['topics' => 'Stories about'],
        'aether-seo.titles.archive_collections' => ['topic_pages' => 'topics'],
        'aether-seo.titles.separator' => ' - ',
    ]);
    $archive = titleRender(['collection' => ['handle' => 'topic_pages'], 'title' => 'Cancer', 'site' => ['name' => 'UAMS']]);
    $removed = titleRender(['collection' => ['handle' => 'post_tags'], 'title' => 'Grants', 'site' => ['name' => 'UAMS']]);

    // Leave the site name off, and point the heading at the site's own view
    config(['aether-seo.titles.separator' => null, 'aether-seo.titles.heading_partial' => 'taxonomies._term_heading']);
    $siteView = titleRender(['taxonomy' => 'post_tags', 'title' => 'Grants', 'site' => ['name' => 'UAMS']]);

    // Expect the configured phrase and separator, no heading for a collection no longer listed, and the site's view
    expect($archive)->toBe('<title>Stories about Cancer - UAMS</title>')
        ->and($removed)->toBe('<title>Grants</title>')
        ->and($siteView)->toBe('<title>Posts Tagged with Grants</title>');
});

it('takes the taxonomy from a parameter in the term heading tag', function (): void {
    // Render the heading tag with an explicit taxonomy
    $html = trim((string) Antlers::parse('{{ aether_title:term_heading taxonomy="post_categories" }}', ['title' => 'A & B'], true));

    // Expect the phrase and the escaped term title
    expect($html)->toBe('Posts in Category A &amp; B');
});

it('resolves through the partial tag under the add-on namespace', function (): void {
    // Render as a layout includes it
    $html = trim((string) Antlers::parse('{{ partial:aether-seo::title }}', ['title' => 'About', 'site' => ['name' => 'UAMS']], true));

    // Expect the title element
    expect($html)->toBe('<title>About</title>')
        ->and(app('statamic.tags')->get('aether_title'))->toBe(AetherTitle::class);
});

it('renders a real entry through its augmented context', function (): void {
    // An entry with a stored title in a routed collection, saved to this test's own content directory
    $this->useTemporaryContent();
    $collection = Collection::make('pages');
    $collection->routes('/{slug}');
    $collection->save();

    $entry = Entry::make();
    if (! $entry instanceof StatamicEntry) {
        throw new RuntimeException('The entry was not made.');
    }

    $entry->collection('pages');
    $entry->slug('about');
    $entry->data(['title' => 'About & Contact']);
    $entry->save();

    // Expect the stored title, escaped
    $context = $entry->toAugmentedArray();
    expect(titleRender(is_array($context) ? $context : []))->toBe('<title>About &amp; Contact</title>');
});

/**
 * The title tag, given a context and no parameters.
 *
 * @param  array<string, mixed>  $context  The page context.
 * @return AetherTitle The tag, ready to call.
 */
function titleTag(array $context): AetherTitle
{
    // Build the tag with the context and no parameters
    $tag = new AetherTitle;
    $tag->setContext($context);
    $tag->setParameters([]);

    return $tag;
}

it('skips a computed title that is an empty list, and reads a number as its text', function (): void {
    // Expect the stored title after an empty computed one, and a number written out
    expect(titleTag(['document_title' => [], 'title' => 'Stored title', 'site' => ['name' => 'UAMS']])->index())->toBe('Stored title')
        ->and(titleTag(['title' => 2024, 'site' => ['name' => 'UAMS']])->index())->toBe('2024');
});

it('falls back to an empty site name when the context names none', function (): void {
    // Expect an empty title for a page with no title in a site whose name is not text
    expect(titleTag(['site' => ['name' => null]])->index())->toBe('')
        ->and(titleTag(['site' => ['name' => 2024]])->index())->toBe('2024');
});

it('writes the term title alone when the taxonomy has no phrase, and no text for a title that is not text', function (): void {
    // Expect the bare term title, a number written out, and nothing for a list
    expect(titleTag(['taxonomy' => 'no_phrase', 'title' => 'Grants'])->termHeading())->toBe('Grants')
        ->and(titleTag(['taxonomy' => 'no_phrase', 'title' => 2024])->termHeading())->toBe('2024')
        ->and(titleTag(['taxonomy' => 'no_phrase', 'title' => ['Grants']])->termHeading())->toBe('');
});

it('renders the add-on heading when the configured heading view is empty or not a name', function (mixed $partial): void {
    // Configure the heading view
    config(['aether-seo.titles.heading_partial' => $partial, 'aether-seo.titles.separator' => null]);

    // Expect the add-on's own heading
    expect(titleTag(['taxonomy' => 'post_tags', 'title' => 'Grants', 'site' => ['name' => 'UAMS']])->index())->toBe('Posts Tagged with Grants');
})->with([
    'empty' => [''],
    'a number' => [5],
]);
