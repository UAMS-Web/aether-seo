<?php

declare(strict_types=1);

use Statamic\Entries\Entry as StatamicEntry;
use Statamic\Facades\Antlers;
use Statamic\Facades\Blueprint;
use Statamic\Facades\Collection;
use Statamic\Facades\Entry;
use Statamic\Fields\Value;
use Statamic\Fields\Values;

/**
 * Meta keywords from a real replicator field, whose augmented rows are
 * `Statamic\Fields\Values` objects rather than the plain arrays the other
 * partial tests feed (UAMS-Web/aether-seo#58).
 *
 * @command  vendor/bin/pest tests/Integration/KeywordsReplicatorTest.php
 */
it('emits the keywords tag from a real replicator field through the augmented entry', function (): void {
    // Keep the collection and entry this test saves in a directory of its own
    $this->useTemporaryContent();

    // A collection whose blueprint holds the replicator the default config reads
    $blueprint = Blueprint::makeFromFields([
        'alternate_name' => [
            'type' => 'replicator',
            'sets' => ['name' => ['fields' => [['handle' => 'text', 'field' => ['type' => 'text']]]]],
        ],
    ])->setHandle('clinical_expertise');
    Blueprint::shouldReceive('in')->with('collections/clinical_expertise')->andReturn(collect([$blueprint]));
    Collection::make('clinical_expertise')->save();

    // An entry with two rows
    $entry = Entry::make();
    if (! $entry instanceof StatamicEntry) {
        throw new RuntimeException('The entry was not made.');
    }
    $entry->collection('clinical_expertise');
    $entry->slug('exobiology');
    $entry->data([
        'title' => 'Exobiology',
        'alternate_name' => [
            ['id' => 'a', 'type' => 'name', 'enabled' => true, 'text' => 'Exobiology'],
            ['id' => 'b', 'type' => 'name', 'enabled' => true, 'text' => 'Alien Medicine'],
        ],
    ]);
    $entry->save();

    // Confirm the rows really are the shape the bug is about
    $context = $entry->toAugmentedArray();
    if (! is_array($context)) {
        throw new RuntimeException('The entry has no augmented context.');
    }
    $field = $context['alternate_name'] ?? null;
    $rows = $field instanceof Value ? $field->value() : null;
    expect(is_array($rows) ? ($rows[0] ?? null) : null)->toBeInstanceOf(Values::class);

    // Render the partial against the entry's augmented context
    $html = (string) Antlers::parse('{{ partial:aether-seo::seo_meta }}', $context, true);

    // Expect both keywords, in field order
    expect($html)->toContain('<meta name="keywords" content="Exobiology, Alien Medicine">');
});
