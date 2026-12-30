<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Seo\Robots;

/**
 * Keeps one marker file for each site whose "discourage search engines" setting
 * is on, for a web server rule to read.
 *
 * A marker is named after the site's handle. While every site has the setting
 * on, a further marker, {@see EVERY_SITE}, covers the folders sites share. Its
 * name holds a period, which a site handle cannot.
 */
final class NoindexMarkers
{
    /**
     * The marker that covers shared folders.
     *
     * @var string
     */
    public const string EVERY_SITE = 'all.sites';

    /**
     * The directory the markers are kept in.
     *
     * @return string The configured directory, or `storage/aether-seo/noindex`.
     */
    public static function directory(): string
    {
        $path = config('aether-seo.robots.files.marker_path');

        return is_string($path) && $path !== '' ? rtrim($path, '/\\') : storage_path('aether-seo/noindex');
    }

    /**
     * Make the markers match the stored settings.
     *
     * Writes the marker of every site with the setting on and removes every
     * other file in the directory, so a marker left by a renamed or deleted
     * site does not stay behind.
     *
     * @return list<string> The files that could not be written or removed; empty when the markers match.
     */
    public static function sync(): array
    {
        $directory = self::directory();
        $wanted = SiteIndexing::discouragedSites();
        if (SiteIndexing::discouragedEverywhere()) {
            $wanted[] = self::EVERY_SITE;
        }

        if ($wanted !== [] && ! is_dir($directory) && ! @mkdir($directory, 0755, true) && ! is_dir($directory)) {
            return [$directory];
        }

        $failed = [];
        foreach ($wanted as $name) {
            $file = $directory.'/'.$name;
            if (! is_file($file) && @file_put_contents($file, '') === false) {
                $failed[] = $file;
            }
        }

        foreach (is_dir($directory) ? (scandir($directory) ?: []) : [] as $name) {
            $file = $directory.'/'.$name;
            if (is_file($file) && ! str_starts_with($name, '.') && ! in_array($name, $wanted, true) && ! @unlink($file)) {
                $failed[] = $file;
            }
        }

        return $failed;
    }
}
