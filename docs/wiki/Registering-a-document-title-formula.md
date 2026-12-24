A collection's entries need a `<title>` composed from more than their stored title, such as a provider's name, specialty and brand, and two entries must never render the same one.

## Steps

1. In your add-on's service provider, write the formula as a closure that takes the entry and returns the title. Include the stored `title`, because only entries whose stored titles match are compared for duplicates.

   ```php
   use Statamic\Entries\Entry;

   $compose = static fn (Entry $entry): string => implode(' | ', array_filter([
       $entry->get('title'),
       $entry->get('specialty'),
       'UAMS Health',
   ]));
   ```

2. Register it for the collection on `DocumentTitles`, passing the result through `TitleOrdinals::unique()`:

   ```php
   use UAMSWeb\Aether\Seo\Titles\DocumentTitles;
   use UAMSWeb\Aether\Seo\Titles\TitleOrdinals;

   app(DocumentTitles::class)->register('people', static fn (Entry $entry): string => app(TitleOrdinals::class)
       ->unique($entry, $compose($entry), $compose));
   ```

   Registering in `register()` or `boot()` both work: the add-on applies formulas once the application has booted, and applies later ones at once.

3. Open two `people` entries named "John Smith, MD" with the specialty "Surgery". Their titles read `John Smith, MD | Surgery | UAMS Health` and `John Smith, MD | Surgery | UAMS Health (2)`; the entry with the lower id keeps the plain title. An entry whose composed title is unique gets no number.

The formula reaches the page as the entry's `document_title` field, which `{{ partial:aether-seo::title }}` prefers over the stored title. The stored `title` itself is never changed, so breadcrumbs and the Control Panel still show it.

## Reference

- [Tags, partials and fieldsets](Tags-partials-and-fieldsets.md): `aether-seo::title` and `{{ aether_title }}`.
- [Configuration](Configuration.md): the `titles` keys for term and archive pages.
