<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Seo\Http\Controllers;

use Illuminate\Http\Response;
use Statamic\Facades\GlobalSet;
use Statamic\Facades\Site;
use Statamic\Globals\GlobalSet as StatamicGlobalSet;
use Statamic\Globals\Variables;
use Statamic\Sites\Site as StatamicSite;
use UAMSWeb\Aether\Seo\Robots\RobotsTxt;

/**
 * Serves `/robots.txt` for the whole domain.
 *
 * It prints the crawler rules stored on a global set's field, named by the
 * `robots.txt_global` and `robots.txt_field` config keys, and appends a `Sitemap:`
 * line pointing at `/sitemaps.xml` on the default site unless
 * `robots.txt_sitemap` is off. The provider registers the route only when the host
 * has not defined its own.
 */
final class RobotsController
{
    /**
     * Render the plain-text robots.txt.
     *
     * @return Response The body as `text/plain; charset=utf-8`.
     */
    public function __invoke(): Response
    {
        // Compose the body from the stored rules and the sitemap index URL
        $sitemap = config('aether-seo.robots.txt_sitemap', true) === false ? null : self::sitemapIndexUrl();
        $body = RobotsTxt::body(self::storedRules(), $sitemap);

        return response($body, 200, ['Content-Type' => 'text/plain; charset=utf-8']);
    }

    /**
     * The crawler rules stored on the configured global set and field.
     *
     * @return string The rules, or an empty string when the global set, its default-site variables or the value is missing.
     */
    private static function storedRules(): string
    {
        // Read the configured handles, falling back to the defaults
        $global = config('aether-seo.robots.txt_global');
        $field = config('aether-seo.robots.txt_field');
        $global = is_string($global) && $global !== '' ? $global : 'seo';
        $field = is_string($field) && $field !== '' ? $field : 'robots';

        // Read the field from the global set's default-site variables
        $set = GlobalSet::findByHandle($global);
        $variables = $set instanceof StatamicGlobalSet ? $set->inDefaultSite() : null;
        $rules = $variables instanceof Variables ? $variables->get($field) : null;

        return is_string($rules) ? $rules : '';
    }

    /**
     * The sitemap index URL on the default site.
     *
     * @return string The absolute URL, or `/sitemaps.xml` when the default site has no URL.
     */
    private static function sitemapIndexUrl(): string
    {
        // Build it from the default site's absolute URL, which ends in a slash when the host enforces trailing slashes
        $site = Site::default();
        // A narrowing guard for static analysis: the default site is always a site.
        // @pest-mutate-ignore: InstanceOfToTrue
        $url = $site instanceof StatamicSite ? $site->absoluteUrl() : null;

        // A narrowing guard for static analysis: a site's absolute URL is always a string.
        // @pest-mutate-ignore: EmptyStringToNotEmpty
        return rtrim(is_string($url) ? $url : '', '/').'/sitemaps.xml';
    }
}
