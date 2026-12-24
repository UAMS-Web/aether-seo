One entry per symptom, as you meet it: what the page does, its cause, and the fix.

- [A page has no meta description](#a-page-has-no-meta-description)
- [A syndicated clinical resource points its canonical at itself](#a-syndicated-clinical-resource-points-its-canonical-at-itself)
- [A canonical override is ignored](#a-canonical-override-is-ignored)
- [robots.txt shows the host's old rules](#robotstxt-shows-the-hosts-old-rules)
- [A collection is missing from the sitemap](#a-collection-is-missing-from-the-sitemap)
- [seo:audit reports a page you cannot find](#seoaudit-reports-a-page-you-cannot-find)
- [Fixed](#fixed)

## A page has no meta description

The page source has `og:title` and `twitter:card` but no `<meta name="description">` and no `og:description`.

**Cause:** none of the fields in `head.description` has a value on the entry, or the first one that does is stored as rich text. A rich-text value is dropped rather than written, so it cannot break the page.

**Fix:** fill the entry's `excerpt`, or add the field your collection uses to [`head.description`](Configuration.md#head). A rich-text value must be re-saved as plain text.

## A syndicated clinical resource points its canonical at itself

A clinical resource with *syndication* on and a source URL set has `<link rel="canonical">` naming its own page.

**Cause:** the syndication rule lives in `uams-web/aether-clinical`, which registers it as a canonical source (`UAMS-Web/aether-clinical#304`). Until that add-on registers it, the chain falls through to the entry's own URL.

**Fix:** update `uams-web/aether-clinical` to a release that registers the rule. See [Adding a canonical URL source](Adding-a-canonical-URL-source.md).

## A canonical override is ignored

An editor set *Canonical URL*, and the page still names its own address.

**Cause:** the value is not an absolute `http` or `https` URL. A relative path such as `/about`, a value without a scheme such as `www.uams.edu/about`, or another scheme is ignored, and the next source applies.

**Fix:** enter the full address, starting with `https://`.

## robots.txt shows the host's old rules

`/robots.txt` answers, but a change to the add-on's config or to the `robots` field does not show, or the body has no `Sitemap:` line.

**Cause:** the host still defines its own `/robots.txt` route. The add-on registers its route only when no other `GET` route for the path exists, so the host's keeps serving.

**Fix:** delete the host's route and its controller, then clear the route cache with `php artisan route:clear`.

## A collection is missing from the sitemap

A site's `sitemap.xml` lists no entry from a collection whose pages are public.

**Cause:** Sitemapamic lists only the collections in its `collections` setting, which the add-on fills from `sitemap.collections` with no wildcard. A collection added later is left out until it is listed. A host's own `config/sitemapamic.php` that sets `collections` replaces the add-on's list.

**Fix:** add the handle to [`sitemap.collections`](Configuration.md#sitemap), or to `collections` in the host's `config/sitemapamic.php` if it has one, then run `php please sitemapamic:clear`.

## seo:audit reports a page you cannot find

A finding names an entry, and its URL shows a different description or title from the one reported.

**Cause:** the page's layout writes its own head tags instead of `aether-seo::seo_meta` and `aether-seo::title`, or a site's `head.description` list names other fields. The audit reports what the add-on's partials would write.

**Fix:** include the add-on's partials in the layout (see [Adding the SEO tags to a layout](Adding-the-SEO-tags-to-a-layout.md)), or list the site's own fields in [`head.description`](Configuration.md#head).

## Fixed

Problems fixed in a release stay here, with the release that fixed them, instead of being deleted.
