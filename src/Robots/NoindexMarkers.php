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
     * other marker, so one left by a renamed or deleted site does not stay
     * behind. Only an empty file with a marker's name is removed, so another
     * file in a shared directory is left alone.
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

        // A directory that cannot be made shows as markers that cannot be written
        if ($wanted !== [] && ! is_dir($directory)) {
            @mkdir($directory, 0755, true);
        }

        $failed = [];
        foreach ($wanted as $name) {
            $file = $directory.'/'.$name;
            if (! is_file($file) && @file_put_contents($file, '') === false) {
                $failed[] = $file;
            }
        }

        // Laravel turns an unsilenced warning into an exception, which would stop the save
        $names = is_dir($directory) ? @scandir($directory) : [];
        if ($names === false) {
            $failed[] = $directory;

            return $failed;
        }

        foreach ($names as $name) {
            $file = $directory.'/'.$name;
            if (self::isStale($file, $name, $wanted) && ! @unlink($file)) {
                $failed[] = $file;
            }
        }

        return $failed;
    }

    /**
     * Whether a file in the directory is a marker that is no longer wanted.
     *
     * @param  string  $file  The file's path.
     * @param  string  $name  The file's name.
     * @param  list<string>  $wanted  The markers that are to stay.
     * @return bool True for an empty file named like a marker and not wanted.
     */
    private static function isStale(string $file, string $name, array $wanted): bool
    {
        $marker = $name === self::EVERY_SITE || preg_match('/^[A-Za-z0-9_-]+$/', $name) === 1;

        return $marker && ! in_array($name, $wanted, true) && is_file($file) && filesize($file) === 0;
    }
}
