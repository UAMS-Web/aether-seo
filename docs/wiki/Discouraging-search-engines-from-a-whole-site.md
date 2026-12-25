A site that is not ready for search, such as one still being built or a copy used for review, can ask search engines to stay away from every page at once. The setting is a toggle on a global set, *Discourage search engines from indexing this site*, and each site has its own.

## What it produces

While the toggle is on for a site, every page on that site carries:

```html
<meta name="robots" content="noindex, nofollow">
```

This replaces whatever the page's own [robots directives](Setting-robots-directives-on-an-entry.md) say: a page with *nosnippet* on still carries only `noindex, nofollow`. Turning the toggle off restores each page's own directives.

## Which site it applies to

The toggle is read for the site the page belongs to, so turning it on for one site leaves the others alone. A site that has not set the toggle itself takes the value of the site its global values are localized from.

## Where it is stored

By default the toggle is the `discourage_indexing` field on the `uams_multisite_settings` global set. An administrator can point the add-on at another global set and field with [`robots.meta_global` and `robots.meta_discourage_field`](Configuration.md#robots), or set either to `null` to switch the setting off entirely. The Control Panel form for that global set belongs to the host site, not to the add-on.

## What it does not change

The setting asks search engines not to index the site; it does not stop anyone visiting it, and it does not change `robots.txt` or the sitemaps. A search engine that has already indexed a page drops it only after it next reads the page and sees the tag.
