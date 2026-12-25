The *Include in XML sitemap* toggle (`include_in_xml_sitemap`) decides whether an entry is listed in its site's `sitemap.xml`, the file that tells search engines which pages a site holds. It is on by default.

## What it produces

An entry that is listed appears in its site's sitemap as one `<url>` element:

```xml
<url>
    <loc>https://www.uams.edu/visitor-parking</loc>
</url>
```

Turning the toggle off removes that element. It writes nothing into the page itself.

## What it cannot override

The toggle can only take a page out. It cannot put back a page the add-on leaves out for another reason:

- **An Editors Only or password-protected entry** is never listed, whatever the toggle says, because the page is not public.
- **An unpublished entry, one that redirects, or one the site does not serve at an address** is never listed.
- **An entry in a collection the sitemap does not cover** is never listed. Which collections are covered is an administrator's setting, [`sitemap.collections`](Configuration.md#sitemap).
- **A collection another package has given its own rule** may decide without the toggle; [Registering a sitemap inclusion rule](Registering-a-sitemap-inclusion-rule.md) explains how such a rule is written.

A localization that has not set the toggle itself takes its origin's value.

## The toggle and noindex are separate

Turning the toggle off does not hide the page from search results, and turning on [*noindex*](Setting-robots-directives-on-an-entry.md) does not take it out of the sitemap. For a page that should not be found by search at all, set both: *noindex* on and *Include in XML sitemap* off.

A change shows in the sitemap once Sitemapamic's cache is cleared or expires; an administrator can clear it with `php please sitemapamic:clear`.
