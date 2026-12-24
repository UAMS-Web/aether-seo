<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Seo\Robots;

/**
 * Composes the body of `robots.txt`.
 *
 * Kept free of Statamic and the request, so the rules and the `Sitemap:` line can
 * be tested without content.
 */
final class RobotsTxt
{
    /**
     * The robots.txt body for the given crawler rules and sitemap index URL.
     *
     * The rules, trimmed, come first when there are any, then a blank line and a
     * single `Sitemap:` line when a sitemap URL is given.
     *
     * @param  string  $rules  The crawler rules as stored; blank when there are none.
     * @param  string|null  $sitemapUrl  The sitemap index URL, or null to leave the line out.
     * @return string The body, ending in a newline unless it is empty.
     */
    public static function body(string $rules, ?string $sitemapUrl): string
    {
        // Trim the stored rules, so stray whitespace does not reach crawlers
        $rules = trim($rules);
        if ($sitemapUrl === null) {
            return $rules === '' ? '' : $rules."\n";
        }

        // Separate the rules from the sitemap line with a blank line
        return ($rules === '' ? '' : $rules."\n\n").'Sitemap: '.$sitemapUrl."\n";
    }
}
