<?php

declare(strict_types=1);

use UAMSWeb\Aether\Seo\Audit\Finding;

/**
 * The README's stated requirements and license must follow `composer.json`,
 * which is what a Packagist or Marketplace visitor and Composer itself read.
 *
 * These are the README's checks that hold for any add-on; the template's own
 * checks on its setup steps were dropped with the template's README.
 *
 * @command  vendor/bin/pest tests/Unit/ReadmeTest.php
 */

/**
 * The parsed `composer.json`.
 *
 * @return array{name: string, license?: string, require: array<string, string>} The manifest's name, license and requirements.
 */
function readmeComposerManifest(): array
{
    /** @var array{name: string, license?: string, require: array<string, string>} */
    return json_decode((string) file_get_contents(dirname(__DIR__, 2).'/composer.json'), true, flags: JSON_THROW_ON_ERROR);
}

/**
 * The README's text.
 *
 * @return string The full contents of `README.md`.
 */
function readmeText(): string
{
    return (string) file_get_contents(dirname(__DIR__, 2).'/README.md');
}

it('states the PHP floor that composer.json requires', function (): void {
    // Strip the constraint operators from the required PHP version
    $floor = ltrim(readmeComposerManifest()['require']['php'], '^>=~ ');

    // Expect the README to state that floor
    expect(readmeText())->toContain('PHP '.$floor.' or later');
});

it('states the statamic/cms floor that composer.json requires', function (): void {
    // Strip the constraint operators from the required Statamic version
    $floor = ltrim(readmeComposerManifest()['require']['statamic/cms'], '^>=~ ');

    // Expect the README to state that floor
    expect(readmeText())->toContain('Statamic '.$floor.' or later');
});

it('names the license that composer.json declares and links LICENSE', function (): void {
    // Read the declared license
    $license = readmeComposerManifest()['license'] ?? null;

    // Expect a declared license, and the README's License section to name it and point at the file
    expect($license)->toBeString()
        ->and(str_replace("\r\n", "\n", readmeText()))->toContain("## License\n\n".$license.'. See [`LICENSE`](LICENSE).');
});

it('requires the package by the name composer.json gives it', function (): void {
    expect(readmeText())->toContain('composer require '.readmeComposerManifest()['name']);
});

it('carries none of the three checks as a job of its own in ci.yml', function (): void {
    // Read the template's own workflow
    $workflow = (string) file_get_contents(dirname(__DIR__, 2).'/.github/workflows/ci.yml');

    // Expect no job under the delivered names, and no step running the delivered scripts
    expect($workflow)->not->toContain('Synced files (')
        ->and($workflow)->not->toContain('Mutation instrument (')
        ->and($workflow)->not->toContain('Registered patches (')
        ->and($workflow)->not->toContain('check-registered-patches.mjs')
        ->and($workflow)->not->toContain('check-synced-files.mjs')
        ->and($workflow)->not->toContain('check-mutation-instrument.php');
});

it('links the files it points readers to, and they exist', function (): void {
    // Check each file the README points readers to
    foreach (['docs/DEVELOPMENT.md', 'docs/SUBMISSION.md'] as $path) {
        // Expect a link to the file, and the file on disk
        expect(readmeText())->toContain('('.$path.')')
            ->and(dirname(__DIR__, 2).'/'.$path)->toBeFile();
    }
});

it('names the neighbors that keep JSON-LD and redirects', function (): void {
    // Read the section that states what the add-on owns
    $section = (string) preg_replace('/\A.*?^## What this add-on owns$(.*?)(?=^## |\z).*\z/ms', '$1', readmeText());

    // Expect the section to exist and to hand each concern to its neighbor
    expect($section)->not->toBe(readmeText())
        ->toContain('[aether-schema](https://github.com/UAMS-Web/aether-schema) owns structured data')
        ->toContain('[aether-redirects](https://github.com/UAMS-Web/aether-redirects) owns redirects');
});

it('documents the namespaced import for each SEO fieldset', function (): void {
    // Check each fieldset the add-on serves
    foreach (['uamsweb_entry_seo_meta', 'uamsweb_entry_seo_robots', 'uamsweb_entry_sitemap'] as $handle) {
        // Expect the README to name its namespaced handle, and the file to exist
        expect(readmeText())->toContain('`aether-seo::'.$handle.'`')
            ->and(dirname(__DIR__, 2).'/resources/fieldsets/'.$handle.'.yaml')->toBeFile();
    }

    // Expect the import change spelled out for a blueprint
    expect(readmeText())->toContain("- import: uamsweb_entry_seo_meta\n# after\n- import: aether-seo::uamsweb_entry_seo_meta");
});

it('documents the head partial and each head config key', function (): void {
    // Expect the include line, and the partial it names to exist
    expect(readmeText())->toContain('{{ partial:aether-seo::seo_meta }}')
        ->and(dirname(__DIR__, 2).'/resources/views/seo_meta.antlers.html')->toBeFile();

    // Expect a table row for each key the head config section carries
    $config = require dirname(__DIR__, 2).'/config/aether-seo.php';
    $head = is_array($config) && is_array($config['head'] ?? null) ? $config['head'] : [];
    expect(array_keys($head))->toBe(['description', 'image', 'keywords']);
    foreach (array_keys($head) as $key) {
        expect(readmeText())->toContain('| `'.$key.'` |');
    }
});

it('documents the canonical partial, its config keys and the registration point', function (): void {
    // Expect the include line, and the partial it names to exist
    expect(readmeText())->toContain('{{ partial:aether-seo::canonical }}')
        ->and(dirname(__DIR__, 2).'/resources/views/canonical.antlers.html')->toBeFile();

    // Expect each canonical config key named with its default
    $config = require dirname(__DIR__, 2).'/config/aether-seo.php';
    $canonical = is_array($config) && is_array($config['canonical'] ?? null) ? $config['canonical'] : [];
    expect($canonical)->toHaveCount(2);
    foreach ($canonical as $key => $default) {
        expect(readmeText())->toContain('`canonical.'.$key.'` names (`'.(is_string($default) ? $default : '').'` by default)');
    }

    // Expect the registration call
    expect(readmeText())->toContain('app(CanonicalUrl::class)->register(');
});

it('documents the robots.txt route and each of its config keys with its default', function (): void {
    // Expect the route and the host-precedence note
    expect(readmeText())->toContain('## robots.txt')
        ->and(readmeText())->toContain('A host that defines its own `/robots.txt` route keeps it');

    // Expect a table row for each robots.txt key with its default
    $config = require dirname(__DIR__, 2).'/config/aether-seo.php';
    $robots = is_array($config) && is_array($config['robots'] ?? null) ? $config['robots'] : [];
    $keys = array_filter(array_keys($robots), static fn (int|string $key): bool => str_starts_with((string) $key, 'txt_'));
    expect($keys)->toHaveCount(4);
    foreach ($keys as $key) {
        $default = $robots[$key];
        $shown = is_bool($default) ? ($default ? 'true' : 'false') : (is_string($default) ? $default : '');
        expect(readmeText())->toContain('| `robots.'.$key.'` | `'.$shown.'` |');
    }
});

it('documents the sitemap index, the Sitemapamic settings and the sitemap config keys', function (): void {
    // Expect the index, the include mapping and the host-file rule
    expect(readmeText())->toContain('## Sitemaps')
        ->and(readmeText())->toContain('`/sitemaps.xml`')
        ->and(readmeText())->toContain('`mappings.include`: `meta_include_in_xml_sitemap`')
        ->and(readmeText())->toContain('A host that publishes its own `config/sitemapamic.php` keeps every key the file sets');

    // Expect each default collection named, and a row for each sitemap key
    $config = require dirname(__DIR__, 2).'/config/aether-seo.php';
    $sitemap = is_array($config) && is_array($config['sitemap'] ?? null) ? $config['sitemap'] : [];
    expect($sitemap)->toHaveCount(3);
    $collections = is_array($sitemap['collections'] ?? null) ? $sitemap['collections'] : [];
    expect($collections)->toHaveCount(7);
    foreach ($collections as $handle) {
        expect(readmeText())->toContain('`'.(is_string($handle) ? $handle : '').'`');
    }

    foreach (array_keys($sitemap) as $key) {
        expect(readmeText())->toContain('| `sitemap.'.$key.'` |');
    }
});

it('documents the sitemap inclusion gates and the rule registry', function (): void {
    // Expect both modes, the shadowing warning and a registration example
    expect(readmeText())->toContain('### Which entries a sitemap lists')
        ->and(readmeText())->toContain('- `status`: an Editors Only or password-protected entry is left out')
        ->and(readmeText())->toContain('- `route`: for a collection with no status fields')
        ->and(readmeText())->toContain('a stored `meta_include_in_xml_sitemap` would bypass the gate')
        ->and(readmeText())->toContain('app(SitemapInclusionRules::class)->register(');
});

it('documents the audit command, its exit statuses, every finding type and every config key', function (): void {
    // Expect the command, its options and its exit statuses
    expect(readmeText())->toContain('php artisan seo:audit')
        ->and(readmeText())->toContain('--collection')->toContain('--site')->toContain('--format=json')->toContain('--format=csv')
        ->and(readmeText())->toContain('exits `0` with no findings, `1` with findings, and `2` when it could not run');

    // Expect every finding type named
    foreach (Finding::TYPES as $type) {
        expect(readmeText())->toContain('`'.$type.'`');
    }

    // Expect a table row for each audit key
    $config = require dirname(__DIR__, 2).'/config/aether-seo.php';
    $audit = is_array($config) && is_array($config['audit'] ?? null) ? $config['audit'] : [];
    expect($audit)->toHaveCount(5);
    foreach (array_keys($audit) as $key) {
        expect(readmeText())->toContain('| `audit.'.$key.'` |');
    }
});

it('documents the title partial, its config keys and the registry with a worked example', function (): void {
    // Expect the include line, and the partials it names to exist
    expect(readmeText())->toContain('{{ partial:aether-seo::title }}')
        ->and(dirname(__DIR__, 2).'/resources/views/title.antlers.html')->toBeFile()
        ->and(dirname(__DIR__, 2).'/resources/views/term_heading.antlers.html')->toBeFile();

    // Expect each titles config key named
    $config = require dirname(__DIR__, 2).'/config/aether-seo.php';
    $titles = is_array($config) && is_array($config['titles'] ?? null) ? $config['titles'] : [];
    expect(array_keys($titles))->toBe(['heading_partial', 'term_headings', 'archive_collections', 'separator']);
    foreach (array_keys($titles) as $key) {
        expect(readmeText())->toContain('`titles.'.$key.'`');
    }

    // Expect the registration and the ordinal call in the worked example
    expect(readmeText())->toContain('app(DocumentTitles::class)->register(')
        ->and(readmeText())->toContain('->unique($entry, $compose($entry), $compose)');
});
