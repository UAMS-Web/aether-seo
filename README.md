# Aether SEO

A Statamic add-on for the SEO layer of Aether sites: the SEO fields on entries, the meta description, Open Graph and Twitter card tags, canonical URLs, per-entry meta robots, the document title registry, `robots.txt`, the cross-site sitemap index and a metadata audit command.

The add-on is new. It holds the template's scaffold so far, and the SEO code moves into it from the UAMS site in the tickets listed in [the issue tracker](https://github.com/UAMS-Web/aether-seo/issues).

## Requirements

- PHP 8.4 or later
- Statamic 6.43.2 or later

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
