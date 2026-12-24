Some entries should name another address as their canonical, such as a syndicated article whose original lives on another site, and the rule belongs to the add-on that owns those fields.

## Steps

1. Write a class implementing `CanonicalResolver`. `resolve()` receives the page's Antlers context and returns a URL, or `null` to let the next source decide. `CanonicalUrl::value()` reads a field and unwraps a field `Value`.

   ```php
   use UAMSWeb\Aether\Seo\Canonical\CanonicalResolver;
   use UAMSWeb\Aether\Seo\Canonical\CanonicalUrl;

   class SyndicatedSourceResolver implements CanonicalResolver
   {
       public function resolve(array $context): ?string
       {
           $url = CanonicalUrl::value($context, 'syndication_url');

           return CanonicalUrl::value($context, 'syndication_query') && is_string($url) && $url !== '' ? $url : null;
       }
   }
   ```

2. Register it when your add-on boots:

   ```php
   app(CanonicalUrl::class)->register(new SyndicatedSourceResolver);
   ```

3. Open a syndicated entry. Its `<link rel="canonical">` now carries the source URL, entity-escaped. An entry with an editor-set `robots_canonical_meta` URL still uses that, because the stored override runs before every registered source.

The full order is: the stored override, the registered sources in registration order, the origin entry for a translation that opts in, the entry's own URL, then the current URL.

## Reference

- [Configuration](Configuration.md): the `canonical` keys.
- [Tags, partials and fieldsets](Tags-partials-and-fieldsets.md): `aether-seo::canonical` and `{{ aether_canonical }}`.
