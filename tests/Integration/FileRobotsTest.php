<?php

declare(strict_types=1);

use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Testing\PendingCommand;
use Statamic\Assets\Asset;
use Statamic\Assets\AssetContainer as StatamicAssetContainer;
use Statamic\Facades\AssetContainer;
use Statamic\Facades\CP\Toast;
use Statamic\Facades\GlobalSet;
use Statamic\Facades\Site;
use Statamic\Facades\Stache;
use Statamic\Globals\GlobalSet as StatamicGlobalSet;
use Statamic\Globals\Variables;
use Statamic\Imaging\GlideUrlBuilder;
use Statamic\Stache\Stores\Store;
use UAMSWeb\Aether\Seo\Robots\FileRobots;
use UAMSWeb\Aether\Seo\Robots\NoindexMarkers;

/**
 * Keeping a site's PDFs, images and other files out of search results while its
 * "discourage search engines" setting is on: the marker files the web server
 * rule reads, the command that rebuilds them, and the header on a resized image.
 *
 * @command  vendor/bin/pest tests/Integration/FileRobotsTest.php
 */
beforeEach(function (): void {
    // Keep this test's globals, markers and asset disk in directories of its own
    $root = $this->useTemporaryContent();
    File::ensureDirectoryExists($root);
    $this->markers = $root.'/markers';
    $this->disk = $root.'/disk';
    config(['aether-seo.robots.files.site_folders' => ['assets/files', '/assets/images/']]);

    // Configure three sites, one of which has a handle beginning with another's
    config(['statamic.editions.pro' => true, 'statamic.system.multisite' => true]);
    Site::setSites([
        'health' => ['name' => 'Health', 'url' => '/', 'locale' => 'en_US'],
        'health_kids' => ['name' => 'Kids', 'url' => '/kids/', 'locale' => 'en_US'],
        'research' => ['name' => 'Research', 'url' => '/research/', 'locale' => 'en_US'],
    ]);
});

/**
 * Save the setting for the given sites, each site standing on its own values.
 *
 * @param  array<string, bool>  $bySite  Whether each site discourages search engines.
 */
function fileRobotsSetting(array $bySite): void
{
    // Make the set in every site, none localized from another
    $set = GlobalSet::findByHandle('uams_multisite_settings') ?? GlobalSet::make('uams_multisite_settings');
    if (! $set instanceof StatamicGlobalSet) {
        throw new RuntimeException('The global set was not made.');
    }

    $set->title('Site settings');
    $set->sites(array_fill_keys(array_keys($bySite), null));
    $set->save();

    // Save each site's value
    foreach ($bySite as $site => $on) {
        $variables = $set->in($site) ?? $set->makeLocalization($site);
        if (! $variables instanceof Variables) {
            throw new RuntimeException('The global variables were not made.');
        }

        $variables->data(['discourage_indexing' => $on]);
        $variables->save();
    }
}

/**
 * The pending command an `artisan()` call returns while console output is mocked.
 *
 * @param  PendingCommand|int  $command  What `artisan()` returned.
 * @return PendingCommand The command, ready for expectations.
 */
function fileRobotsCommand(PendingCommand|int $command): PendingCommand
{
    if (! $command instanceof PendingCommand) {
        throw new RuntimeException('Console output is not mocked.');
    }

    return $command;
}

/**
 * Whether the stored setting reads on for a site.
 *
 * @param  string  $site  The site handle.
 */
function fileRobotsStored(string $site): mixed
{
    $set = GlobalSet::findByHandle('uams_multisite_settings');
    $variables = $set instanceof StatamicGlobalSet ? $set->in($site) : null;

    return $variables instanceof Variables ? $variables->value('discourage_indexing') : null;
}

/**
 * Make an asset container whose disk is served from a URL, holding one PNG in a folder.
 *
 * @param  string  $disk  The disk's root directory.
 * @param  string  $url  The disk's URL.
 * @param  string  $folder  The folder the image goes in.
 * @return Asset The saved asset.
 */
function fileRobotsAsset(string $disk, string $url, string $folder): Asset
{
    // Make a container whose disk is served from /assets/images, holding one PNG
    config(['filesystems.disks.seo_robots' => ['driver' => 'local', 'root' => $disk, 'url' => $url]]);
    $store = Stache::store('asset-containers');
    if (! $store instanceof Store) {
        throw new RuntimeException('The asset-containers Stache store is missing.');
    }

    $store->directory(dirname($disk).'/containers');
    $container = AssetContainer::make('seo_robots');
    if (! $container instanceof StatamicAssetContainer) {
        throw new RuntimeException('The asset container was not made.');
    }

    $container->disk('seo_robots');
    $container->save();
    File::ensureDirectoryExists($disk.'/'.$folder);
    File::put($disk.'/'.$folder.'/a.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==', true));
    $asset = $container->makeAsset($folder.'/a.png');
    $asset->save();

    return $asset;
}

/**
 * The marker files now present.
 *
 * @return list<string> The file names, sorted.
 */
function fileRobotsMarkers(): array
{
    $directory = NoindexMarkers::directory();
    $names = is_dir($directory) ? array_map(static fn (SplFileInfo $file): string => $file->getFilename(), File::files($directory)) : [];
    sort($names);

    return $names;
}

it('writes a marker when a site turns the setting on and removes it when the site turns it off', function (): void {
    fileRobotsSetting(['health' => true, 'health_kids' => false, 'research' => false]);
    expect(fileRobotsMarkers())->toBe(['health']);

    fileRobotsSetting(['health' => false, 'health_kids' => false, 'research' => false]);
    expect(fileRobotsMarkers())->toBe([]);
});

it('writes the marker when the site had no values of its own before this save', function (): void {
    fileRobotsSetting(['health' => false, 'health_kids' => false, 'research' => false]);
    $set = GlobalSet::findByHandle('uams_multisite_settings');
    $variables = $set instanceof StatamicGlobalSet ? $set->in('health') : null;
    if (! $set instanceof StatamicGlobalSet || ! $variables instanceof Variables) {
        throw new RuntimeException('The global set was not found.');
    }

    // Remove the values, then let Statamic cache the set's localizations without them
    $variables->delete();
    $set->in('health');
    $added = $set->makeLocalization('health');
    if (! $added instanceof Variables) {
        throw new RuntimeException('The global variables were not made.');
    }

    $added->data(['discourage_indexing' => true]);
    $added->save();

    expect(fileRobotsMarkers())->toBe(['health']);
});

it('leaves alone a file in the directory that is not a marker', function (): void {
    File::ensureDirectoryExists($this->markers);
    File::put($this->markers.'/kept_notes', 'not empty');
    File::put($this->markers.'/kept.log', '');

    fileRobotsSetting(['health' => false, 'health_kids' => false, 'research' => false]);

    expect(fileRobotsMarkers())->toBe(['kept.log', 'kept_notes']);
});

it('covers only the folders of a site with the setting on', function (string $path, bool $covered): void {
    fileRobotsSetting(['health' => true, 'health_kids' => false, 'research' => false]);

    expect(FileRobots::covers($path))->toBe($covered);
})->with([
    'a PDF of the site' => ['/assets/files/health/a.pdf', true],
    'an image deeper in its folder' => ['assets/images/health/news/a.jpg', true],
    'a site whose handle begins with that one' => ['/assets/images/health_kids/a.jpg', false],
    'a site without the setting' => ['/assets/files/research/a.pdf', false],
    'a shared folder' => ['/assets/portraits/a.jpg', false],
    'a file named like the site, not in a folder' => ['/assets/files/health', false],
    'a folder that only starts like a configured one' => ['/assets/files-old/health/a.pdf', false],
]);

it('covers shared folders only while every site has the setting on', function (): void {
    fileRobotsSetting(['health' => true, 'health_kids' => true, 'research' => true]);

    expect(fileRobotsMarkers())->toBe(['all.sites', 'health', 'health_kids', 'research'])
        ->and(FileRobots::covers('/assets/portraits/a.jpg'))->toBeTrue();

    fileRobotsSetting(['health' => true, 'health_kids' => true, 'research' => false]);

    expect(fileRobotsMarkers())->toBe(['health', 'health_kids'])
        ->and(FileRobots::covers('/assets/portraits/a.jpg'))->toBeFalse();
});

it('covers no site folder while none is configured', function (mixed $folders): void {
    fileRobotsSetting(['health' => true, 'health_kids' => false, 'research' => false]);
    config(['aether-seo.robots.files.site_folders' => $folders]);

    expect(FileRobots::covers('/assets/files/health/a.pdf'))->toBeFalse();
})->with([
    'an empty list' => [[]],
    'not a list' => ['assets/files'],
    'blank and non-string entries' => [['', '/', 7]],
]);

it('rebuilds every marker from the stored settings with the command', function (): void {
    fileRobotsSetting(['health' => true, 'health_kids' => false, 'research' => true]);
    File::deleteDirectory($this->markers);
    File::ensureDirectoryExists($this->markers);
    File::put($this->markers.'/gone_site', '');
    File::put($this->markers.'/.gitignore', '*');

    fileRobotsCommand($this->artisan('seo:noindex-markers'))->expectsOutputToContain('for: health, research')->assertSuccessful();

    expect(fileRobotsMarkers())->toContain('health', 'research')->not->toContain('gone_site')
        ->and(File::exists($this->markers.'/.gitignore'))->toBeTrue();
});

it('says so when no site has the setting on', function (): void {
    fileRobotsSetting(['health' => false, 'health_kids' => false, 'research' => false]);

    fileRobotsCommand($this->artisan('seo:noindex-markers'))->expectsOutputToContain('there are no markers')->assertSuccessful();

    expect(is_dir($this->markers))->toBeFalse();
});

it('keeps the markers under storage unless a path is configured', function (mixed $configured): void {
    config(['aether-seo.robots.files.marker_path' => $configured]);

    expect(NoindexMarkers::directory())->toBe(storage_path('aether-seo/noindex'));
})->with([null, '', false]);

it('saves the setting and tells the editor when a marker cannot be written', function (string $blocked): void {
    // Put a file where the directory must go, or a directory where a marker must go
    if ($blocked === 'directory') {
        File::put($this->markers, 'in the way');
    } else {
        File::ensureDirectoryExists($this->markers.'/health');
    }

    $logged = [];
    Log::listen(function (MessageLogged $entry) use (&$logged): void {
        $logged[] = $entry->level.' '.$entry->message;
    });
    Toast::clear();

    fileRobotsSetting(['health' => true, 'health_kids' => false, 'research' => false]);

    expect(fileRobotsStored('health'))->toBeTrue()
        ->and(collect(Toast::toArray())->pluck('message')->implode(' '))->toContain('seo:noindex-markers');
    expect(implode(' ', $logged))->toContain('warning aether-seo: the noindex markers could not be updated');
    fileRobotsCommand($this->artisan('seo:noindex-markers'))->expectsOutputToContain('Could not write or remove')->assertFailed();
})->with(['directory', 'marker']);

it('sends the header with a resized image of a covered file', function (string $folder, bool $everywhere, bool $covered, ?string $since = null): void {
    $asset = fileRobotsAsset($this->disk, '/assets/images', $folder);
    fileRobotsSetting(['health' => true, 'health_kids' => $everywhere, 'research' => $everywhere]);

    $url = new GlideUrlBuilder(['route' => '/img', 'key' => config('app.key')])->build($asset, ['w' => 1]);
    $response = $this->get($url, $since === null ? [] : ['If-Modified-Since' => $since]);

    $response->assertStatus($since === null ? 200 : 304);

    expect($response->headers->get('X-Robots-Tag'))->toBe($covered ? 'noindex, nofollow' : null);
})->with([
    'a site with the setting on' => ['health', false, true],
    'a site without it' => ['research', false, false],
    'a shared folder while every site has it on' => ['shared', true, true],
    'a crawler checking its stored copy' => ['health', false, true, 'Fri, 01 Jan 2100 00:00:00 GMT'],
]);

it('judges a resized image in a subdirectory install by its path within the application', function (): void {
    $asset = fileRobotsAsset($this->disk, '/sub/assets/images', 'health');
    fileRobotsSetting(['health' => true, 'health_kids' => false, 'research' => false]);
    $url = new GlideUrlBuilder(['route' => '/img', 'key' => config('app.key')])->build($asset, ['w' => 1]);

    $response = $this->call('GET', '/sub'.$url, server: [
        'SCRIPT_NAME' => '/sub/index.php',
        'SCRIPT_FILENAME' => public_path('index.php'),
    ]);

    $response->assertOk();

    expect($response->headers->get('X-Robots-Tag'))->toBe('noindex, nofollow');
});

it('leaves every other response alone', function (): void {
    fileRobotsSetting(['health' => true, 'health_kids' => true, 'research' => true]);

    expect($this->get('/robots.txt')->headers->has('X-Robots-Tag'))->toBeFalse();
});
