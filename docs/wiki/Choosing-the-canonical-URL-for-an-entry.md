Every public page carries a `<link rel="canonical">` tag naming the address search engines should credit for its content. Two fields on an entry decide it: the *Canonical URL* override and the *Point the canonical URL at the origin entry* toggle. This page says which to use.

## What canonical does

When the same or nearly the same content lives at more than one address, a search engine picks one as canonical and credits it with the ranking; the others are treated as duplicates. Naming the canonical yourself stops the search engine guessing, and stops two of your own pages competing with each other.

## Localizations are variants, not translations

A localization of an entry on another site is usually a version of it for a different audience, not a translation. Two cases follow:

- **A customized localization**, the usual case: its content differs from its origin's in ways that matter. It should be self-canonical, so it keeps its own ranking. Leave the toggle **off**.
- **A near-duplicate localization**, the rarer case: it is a copy of its origin with little or no change. It should name its origin as canonical, so the origin keeps the ranking and the copy does not dilute it. Turn the toggle **on**.

Because customizing is the usual case, the toggle is **off** by default.

## What to set

The first row that applies decides the page's canonical, in this order:

| Situation | What to set | The page's canonical |
| --- | --- | --- |
| The content's authoritative copy lives at another address, on this site or elsewhere | *Canonical URL* (`robots_canonical_meta`) set to that absolute `http` or `https` address | that address |
| Another add-on owns the rule for this kind of entry, such as a syndicated resource | nothing: that add-on's registered source decides | the address the source gives |
| A near-duplicate localization | *Point the canonical URL at the origin entry* (`canonical_from_origin`) **on** | its origin entry |
| A customized localization | the toggle **off** (the default) | itself |
| An origin entry, not copied from another site | nothing: the toggle has no effect | itself |

The rows follow the order the add-on tries its sources in: the override, then each registered source, then the origin entry when the toggle is on, then the entry's own address. A *Canonical URL* value that is not an absolute `http` or `https` address, such as `/about` or `www.uams.edu/about`, is ignored and the next row applies. [Adding a canonical URL source](Adding-a-canonical-URL-source.md) shows how another add-on registers a source.

## Examples

- A cancer site's *Lung Cancer Screening* page, rewritten with the cancer center's own details: customized, so leave the toggle **off**. It should rank on its own for that site's searches.
- A department site's *Visitor Parking* page, copied word for word from the main site: near-duplicate, so turn the toggle **on** and let the main page own the result.
- A news story republished from a partner's site, where the partner's address is the original: set *Canonical URL* to the partner's address.

When in doubt, leave the toggle **off**. A customized page wrongly pointed at its origin disappears from search results, which is worse than two similar pages both being indexed.

## The tag it produces

```html
<link rel="canonical" href="https://www.uams.edu/visitor-parking">
```

The `aether-seo::canonical` partial writes it, entity-escaped; [Tags, partials and fieldsets](Tags-partials-and-fieldsets.md) lists the partial and the `{{ aether_canonical }}` tag behind it.
