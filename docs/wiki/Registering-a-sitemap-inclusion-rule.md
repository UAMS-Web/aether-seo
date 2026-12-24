A collection's entries can be published and still not belong in a site's `sitemap.xml`, such as a person with no profile page or an article redirected away by an unpublished parent. The rule belongs to the add-on that owns those fields, and it replaces the gate [`sitemap.inclusion`](Configuration.md#sitemap) would apply to the collection.

## Steps

1. Make sure the collection is listed in [`sitemap.collections`](Configuration.md#sitemap), or Sitemapamic reads none of its entries.

2. In your add-on's service provider, register the rule for the collection on `SitemapInclusionRules`. The closure receives the entry and the value stored under `meta_include_in_xml_sitemap`, which is null unless something stored one, and returns whether the entry is listed. Call `SitemapInclusion::shouldInclude()` to keep the Editors Only, password and editor toggle checks:

   ```php
   use Statamic\Entries\Entry;
   use UAMSWeb\Aether\Seo\Sitemaps\SitemapInclusion;
   use UAMSWeb\Aether\Seo\Sitemaps\SitemapInclusionRules;

   app(SitemapInclusionRules::class)->register('people', static fn (Entry $entry, mixed $stored): bool => $entry->get('profile_page_query') !== false
       && SitemapInclusion::shouldInclude(
           $entry->value('editors_only'),
           $entry->value('password_protected'),
           $entry->value(SitemapInclusion::EDITOR_TOGGLE_HANDLE),
       ));
   ```

   Registering in `register()` or `boot()` both work: the add-on applies rules once the application has booted, and applies later ones at once. A later registration for the same collection replaces the earlier one.

3. Run `php please sitemapamic:clear`, then open the site's `sitemap.xml`. An entry the rule rejects is absent; the others are listed as before.

Never add a field named `meta_include_in_xml_sitemap` to a blueprint. Sitemapamic reads a stored value before the computed, so a stored one bypasses the rule. The editor toggle is `include_in_xml_sitemap` from the `aether-seo::uamsweb_entry_sitemap` fieldset.

## Reference

- [Configuration](Configuration.md#sitemap): `sitemap.collections` and `sitemap.inclusion`.
- [Tags, partials and fieldsets](Tags-partials-and-fieldsets.md): the `uamsweb_entry_sitemap` fieldset.
