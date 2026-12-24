<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Seo\Http\Controllers;

use Illuminate\Http\Response;
use Statamic\Facades\Site;
use Statamic\Sites\Site as StatamicSite;
use XMLWriter;

/**
 * Serves the cross-site sitemap index at `/sitemaps.xml`.
 *
 * Sitemapamic serves one `sitemap.xml` per site and no index across them. This
 * writes a `<sitemapindex>` with one `<loc>` per configured site, so the single
 * `Sitemap:` line in `/robots.txt` reaches every site's sitemap. The provider
 * registers the route only when the host has not defined its own.
 */
final class SitemapIndexController
{
    /**
     * Render the sitemap index.
     *
     * @return Response The index as `application/xml`.
     */
    public function __invoke(): Response
    {
        // Write with XMLWriter, so every <loc> is XML-escaped
        $writer = new XMLWriter;
        $writer->openMemory();
        $writer->startDocument('1.0', 'UTF-8');
        $writer->startElement('sitemapindex');
        $writer->writeAttribute('xmlns', 'http://www.sitemaps.org/schemas/sitemap/0.9');

        // One <sitemap> per site, pointing at the sitemap Sitemapamic serves for it
        $sites = Site::all();
        foreach (is_iterable($sites) ? $sites : [] as $site) {
            if (! $site instanceof StatamicSite) {
                continue;
            }

            $url = $site->absoluteUrl();
            $writer->startElement('sitemap');
            $writer->writeElement('loc', rtrim(is_string($url) ? $url : '', '/').'/sitemap.xml');
            $writer->endElement();
        }

        // Close every open element and the document
        $writer->endDocument();

        return response($writer->outputMemory(), 200, ['Content-Type' => 'application/xml']);
    }
}
