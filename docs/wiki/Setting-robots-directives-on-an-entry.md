The toggles on an entry's *Meta Robots* fields ask search engines to treat the page differently: leave it out of results, ignore its links, and so on. Each toggle that is on adds one directive to the page's `<meta name="robots">` tag.

## The toggles and what each adds

| Toggle | Field | Directive | What a search engine does |
| --- | --- | --- | --- |
| Do not display this page in search engine results | `robots_index_meta` | `noindex` | Leaves the page out of its results. |
| Do not follow links for this page | `robots_follow_meta` | `nofollow` | Does not follow the page's links. |
| Do not index images for this page | `robots_imageindex_meta` | `noimageindex` | Does not index the page's images. An image linked from another page can still be indexed. |
| Do not display a "Cached" link in the Google search results | `robots_archive_meta` | `noarchive` | Shows no cached copy of the page. |
| Do not display a description in search results for this page | `robots_snippet_meta` | `nosnippet` | Shows no text snippet under the result. |
| Do not use Open Directory project metadata | `robots_odp_meta` | none | Nothing: no search engine reads `noodp` since the directory closed, so the add-on stores the value and never writes it. |

## The tag they produce

Every directive that is on goes into one tag, in the order of the table, separated by a comma and a space. An entry with *noindex* and *nosnippet* on carries:

```html
<meta name="robots" content="noindex, nosnippet">
```

An entry with no toggle on carries no robots tag at all, which search engines read as "index this page and follow its links".

## Two things that override the toggles

- **The site-wide setting.** While a site is set to discourage search engines, every page on it carries `noindex, nofollow` whatever its toggles say. See [Discouraging search engines from a whole site](Discouraging-search-engines-from-a-whole-site.md).
- **The origin entry.** A localization that has not set a toggle itself takes its origin's value. Turn a toggle on or off on the localization to depart from the origin.

## What the toggles do not change

*noindex* keeps a page out of search results, but the page can still be listed in the site's `sitemap.xml`; the [sitemap toggle](Choosing-whether-an-entry-is-in-the-sitemap.md) decides that. The [metadata audit](Tags-partials-and-fieldsets.md#console-command) reports every page with *noindex* on, so a page hidden by mistake is easy to find.

The `aether-seo::robots` partial writes the tag; [Tags, partials and fieldsets](Tags-partials-and-fieldsets.md) lists it and the `{{ aether_robots }}` tag behind it.
