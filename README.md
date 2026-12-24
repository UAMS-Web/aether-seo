# Aether SEO

A Statamic add-on for the SEO layer of Aether sites: the SEO fields on entries, the meta description, Open Graph and Twitter card tags, canonical URLs, per-entry meta robots, the document title registry, `robots.txt`, the cross-site sitemap index and a metadata audit command.

The add-on is new. It registers its service provider, its configuration and its view and fieldset namespaces so far, and the SEO code moves into it from the UAMS site in the tickets listed in [the issue tracker](https://github.com/UAMS-Web/aether-seo/issues).

## What this add-on owns

This add-on owns the metadata a page carries about itself and the files that tell crawlers what a site holds: the SEO fields on entries, the head tags, document titles, canonical URLs, meta robots, `robots.txt`, the sitemaps and the metadata audit.

Two neighbors keep their own concerns, and this add-on does not duplicate them:

- [aether-schema](https://github.com/UAMS-Web/aether-schema) owns structured data: the JSON-LD a page carries.
- [aether-redirects](https://github.com/UAMS-Web/aether-redirects) owns redirects: where an old or moved URL sends a visitor.

## Requirements

- PHP 8.4 or later
- Statamic 6.43.2 or later

Composer also installs [aether-shared](https://github.com/UAMS-Web/aether-shared), whose shared fieldsets the robots fields are to reuse, and [Sitemapamic](https://github.com/mitydigital/statamic-sitemapamic) 4, which serves the sitemaps.

## Installation

```bash
composer require uams-web/aether-seo
```

Statamic discovers the service provider through `extra.laravel.providers` in `composer.json`, so there is nothing to register by hand. To change the add-on's settings, publish its configuration to the host's `config/` directory:

```bash
php artisan vendor:publish --tag=aether-seo-config
```

## License

No license has been chosen yet. It waits on the general decision from UAMS legal in [`UAMS-Web/uams-statamic#261`](https://github.com/UAMS-Web/uams-statamic/issues/261).

## Development

- [Development guide](docs/DEVELOPMENT.md): the host application the add-on is exercised in, and the commands to run.
- [Submission checklist](docs/SUBMISSION.md): the Packagist and Marketplace steps.
- `composer ci` runs the gate: repository guards, Pint, Rector, Larastan and Pest.
