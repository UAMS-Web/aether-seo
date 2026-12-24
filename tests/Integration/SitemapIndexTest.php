<?php

declare(strict_types=1);

use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\Route;
use Statamic\Facades\Site;
use Statamic\Sites\Site as StatamicSite;
use Statamic\Statamic;
use UAMSWeb\Aether\Seo\Http\Controllers\SitemapIndexController;

use function Pest\Laravel\get;

/**
 * `/sitemaps.xml`: one escaped `<loc>` per site, the route's precedence rules, and
 * the Sitemapamic settings the add-on fills.
 */

/**
 * A site stub whose absolute URL is the given value.
 *
 * @param  string|null  $url  The absolute URL.
 * @return StatamicSite The stub.
 */
function sitemapIndexSite(?string $url): StatamicSite
{
    $site = Mockery::mock(StatamicSite::class);
    $site->shouldReceive('absoluteUrl')->andReturn($url);
    if (! $site instanceof StatamicSite) {
        throw new RuntimeException('The mock is not a site.');
    }

    return $site;
}

/**
 * The index the controller writes, parsed.
 *
 * @return array{0: string, 1: SimpleXMLElement} The body and its parsed document.
 */
function sitemapIndexBody(): array
{
    // Invoke the controller and parse what it wrote
    $controller = new SitemapIndexController;
    $body = (string) $controller()->getContent();
    $xml = simplexml_load_string($body);
    if (! $xml instanceof SimpleXMLElement) {
        throw new RuntimeException('The index is not valid XML.');
    }

    return [$body, $xml];
}

/**
 * Rebuild the routes as a host boots: the host's own routes first, then Statamic's
 * web routes, where the add-on registers its own.
 *
 * @param  Closure(): void  $host  Registers the host's routes.
 */
function sitemapIndexReloadRoutes(Closure $host): void
{
    Route::setRoutes(new RouteCollection);
    $host();
    Route::middleware('web')->group(static function (): void {
        Statamic::additionalWebRoutes();
    });
    Route::getRoutes()->refreshNameLookups();
}

it("lists every configured site's sitemap as valid XML", function (): void {
    // Configure three sites, one on another domain and one under a path
    config(['statamic.system.multisite' => true, 'statamic.editions.pro' => true]);
    Site::setSites([
        'default' => ['name' => 'Main', 'url' => 'https://www.example.test/', 'locale' => 'en_US'],
        'health' => ['name' => 'Health', 'url' => 'https://www.example.test/health/', 'locale' => 'en_US'],
        'other' => ['name' => 'Other', 'url' => 'https://other.example.test', 'locale' => 'en_US'],
    ]);

    // Request the index on the default site's domain
    $response = get('https://www.example.test/sitemaps.xml');
    $response->assertOk()->assertHeader('Content-Type', 'application/xml');
    $xml = simplexml_load_string((string) $response->getContent());
    if (! $xml instanceof SimpleXMLElement) {
        throw new RuntimeException('The index is not valid XML.');
    }

    // Expect a sitemap index in the sitemaps.org namespace with each site's sitemap
    $locs = [];
    foreach ($xml->sitemap as $sitemap) {
        $locs[] = (string) $sitemap->loc;
    }

    expect($xml->getName())->toBe('sitemapindex')
        ->and($xml->getDocNamespaces())->toBe(['' => 'http://www.sitemaps.org/schemas/sitemap/0.9'])
        ->and($locs)->toBe([
            'https://www.example.test/sitemap.xml',
            'https://www.example.test/health/sitemap.xml',
            'https://other.example.test/sitemap.xml',
        ]);
});

it('escapes a site URL that holds XML special characters', function (): void {
    // A site whose URL carries an ampersand, a quote and angle brackets
    Site::shouldReceive('all')->once()->andReturn(collect([sitemapIndexSite("https://example.test/a&b/<c>'d/")]));

    // Write the index
    [$body, $xml] = sitemapIndexBody();

    // Expect the characters escaped in the body and the URL intact once parsed
    expect($body)->toContain("<loc>https://example.test/a&amp;b/&lt;c&gt;'d/sitemap.xml</loc>")
        ->and((string) $xml->sitemap[0]->loc)->toBe("https://example.test/a&b/<c>'d/sitemap.xml");
});

it('starts with the XML declaration and closes the index', function (): void {
    // Two sites, with and without a trailing slash
    Site::shouldReceive('all')->once()->andReturn(collect([sitemapIndexSite('https://alpha.test/'), sitemapIndexSite('https://beta.test')]));

    // Write the index
    [$body, $xml] = sitemapIndexBody();

    // Expect the declaration, one sitemap per site and one slash before the file name
    expect($body)->toStartWith('<?xml version="1.0" encoding="UTF-8"?>')
        ->and(trim($body))->toEndWith('</sitemapindex>')
        ->and($xml->sitemap)->toHaveCount(2)
        ->and((string) $xml->sitemap[0]->loc)->toBe('https://alpha.test/sitemap.xml')
        ->and((string) $xml->sitemap[1]->loc)->toBe('https://beta.test/sitemap.xml');
});

it('skips anything in the site list that is not a site', function (): void {
    // A site list holding a string before a site
    Site::shouldReceive('all')->once()->andReturn(collect(['not-a-site', sitemapIndexSite('https://only.test')]));

    // Write the index
    [, $xml] = sitemapIndexBody();

    // Expect the site alone
    expect($xml->sitemap)->toHaveCount(1)
        ->and((string) $xml->sitemap[0]->loc)->toBe('https://only.test/sitemap.xml');
});

it('points at the root sitemap when a site has no URL', function (): void {
    // A site with no absolute URL
    Site::shouldReceive('all')->once()->andReturn(collect([sitemapIndexSite(null)]));

    // Write the index
    [, $xml] = sitemapIndexBody();

    // Expect a root-relative location
    expect((string) $xml->sitemap[0]->loc)->toBe('/sitemap.xml');
});

it('writes an empty index when the site list is not a list', function (): void {
    // A site list that is not iterable
    Site::shouldReceive('all')->once()->andReturn(null);

    // Write the index
    [$body, $xml] = sitemapIndexBody();

    // Expect a valid, empty sitemap index
    expect($body)->toStartWith('<?xml version="1.0"')
        ->and($xml->getName())->toBe('sitemapindex')
        ->and(isset($xml->sitemap))->toBeFalse();
});

it('lets a host route for /sitemaps.xml take precedence', function (): void {
    // Load the routes with a host that serves the index itself
    sitemapIndexReloadRoutes(static function (): void {
        Route::get('sitemaps.xml', static fn (): string => 'host index')->name('host.sitemaps');
    });

    // Request the path
    $response = get('/sitemaps.xml');

    // Expect the host's body, no add-on index route, and the robots route still registered
    expect($response->getContent())->toBe('host index')
        ->and(Route::getRoutes()->getByName('aether-seo.sitemap-index'))->toBeNull()
        ->and(Route::getRoutes()->getByName('aether-seo.robots'))->not->toBeNull();
});

it('registers no index route when the config turns it off', function (): void {
    // Turn the route off and load the routes
    config(['aether-seo.sitemap.index_route' => false]);
    sitemapIndexReloadRoutes(static function (): void {});

    // Expect no index route
    expect(Route::getRoutes()->getByName('aether-seo.sitemap-index'))->toBeNull()
        ->and(Route::getRoutes()->getByName('aether-seo.robots'))->not->toBeNull();
});

it("registers the index route under its own name, for the add-on's controller", function (): void {
    // Look the route up by name
    $route = Route::getRoutes()->getByName('aether-seo.sitemap-index');

    // Expect the GET sitemaps.xml route on the index controller
    expect($route?->uri())->toBe('sitemaps.xml')
        ->and($route?->methods())->toContain('GET')
        ->and($route?->getActionName())->toBe(SitemapIndexController::class);
});

it('fills the Sitemapamic settings once the application has booted', function (): void {
    // Expect the add-on's collection list, no taxonomies, no defaults and the include mapping
    expect(config('sitemapamic.collections'))->toBe(config('aether-seo.sitemap.collections'))
        ->and(config('sitemapamic.collections'))->toContain('pages')->toContain('post_tags')->not->toContain('*')
        ->and(config('sitemapamic.taxonomies'))->toBe([])
        ->and(config('sitemapamic.defaults'))->toBe(['changefreq' => null, 'priority' => null])
        ->and(config('sitemapamic.mappings.include'))->toBe('meta_include_in_xml_sitemap');
});
