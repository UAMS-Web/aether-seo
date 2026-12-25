This wiki documents Aether SEO, the Statamic add-on that writes the SEO tags into the head of an Aether site: the document title, the meta description, the Open Graph and Twitter card tags, the canonical URL and the meta robots tag. It also serves the SEO fieldsets an entry blueprint imports, `robots.txt` and the cross-site sitemap index, fills Sitemapamic's settings, keeps entries that are not public out of each sitemap, and audits entry metadata with `php please seo:audit`. The [README](https://github.com/UAMS-Web/aether-seo#readme) keeps an overview, the requirements and installation.

## Getting started

- [Installation (README)](https://github.com/UAMS-Web/aether-seo#installation): add the package to a Statamic install.
- [Adding the SEO tags to a layout](Adding-the-SEO-tags-to-a-layout.md): put the title, meta, social, canonical and robots tags in a layout's head.

## Guides

- [Registering a document title formula](Registering-a-document-title-formula.md): give one collection's entries a composed `<title>`, kept unique.
- [Adding a canonical URL source](Adding-a-canonical-URL-source.md): point some entries' canonical URL somewhere else from another add-on.
- [Registering a sitemap inclusion rule](Registering-a-sitemap-inclusion-rule.md): decide from another add-on which of a collection's entries a sitemap lists.

## Troubleshooting

- [Troubleshooting](Troubleshooting.md): one entry per symptom, with its cause and fix.

## Reference

- [Configuration](Configuration.md): every key in `config/aether-seo.php`.
- [Tags, partials and fieldsets](Tags-partials-and-fieldsets.md): what a template and a blueprint can use, the routes the add-on serves and its console command.

## Project

- [Project](Project.md): where the add-on is developed and how to report a problem.
