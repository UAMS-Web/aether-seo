<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Seo\Robots;

/**
 * Decides whether a public file is to be kept out of search results.
 *
 * A file has no page to hold a `noindex` tag, so it gets an `X-Robots-Tag`
 * response header. A folder directly inside one of the configured site folders
 * belongs to the site it is named after, and follows that site's setting. Every
 * other file may be used by several sites, so it is covered only while every
 * site has the setting on.
 */
final class FileRobots
{
    /**
     * The header the web server or the add-on sends for a covered file.
     *
     * @var string
     */
    public const string HEADER = 'X-Robots-Tag';

    /**
     * Whether the file at a public URL path is covered.
     *
     * @param  string  $path  The path of the file's URL, such as `/assets/files/health/a.pdf`.
     * @return bool True when the file is to carry the header.
     */
    public static function covers(string $path): bool
    {
        $site = self::siteOf($path);

        return ($site !== null && SiteIndexing::discouraged($site)) || SiteIndexing::discouragedEverywhere();
    }

    /**
     * The site folder a path is in.
     *
     * @param  string  $path  The path of the file's URL.
     * @return string|null The name of the folder directly inside a configured site folder, or null when the path is in none.
     */
    private static function siteOf(string $path): ?string
    {
        $path = trim($path, '/');
        $folders = config('aether-seo.robots.files.site_folders');

        foreach (array_filter(is_array($folders) ? $folders : [], is_string(...)) as $folder) {
            // A blank entry becomes a lone slash, which no trimmed path begins with
            $prefix = trim($folder, '/').'/';
            if (! str_starts_with($path, $prefix)) {
                continue;
            }

            // The site folder is the next segment, and only when something is inside it
            $parts = explode('/', substr($path, strlen($prefix)), 2);
            if (count($parts) === 2) {
                return $parts[0];
            }
        }

        return null;
    }
}
