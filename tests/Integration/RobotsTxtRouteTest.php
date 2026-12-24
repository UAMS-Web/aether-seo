<?php

declare(strict_types=1);

use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\Route;
use Statamic\Facades\GlobalSet;
use Statamic\Facades\Site;
use Statamic\Facades\URL;
use Statamic\Globals\GlobalSet as StatamicGlobalSet;
use Statamic\Globals\Variables;
use Statamic\Sites\Site as StatamicSite;
use Statamic\Statamic;
use UAMSWeb\Aether\Seo\Http\Controllers\RobotsController;

use function Pest\Laravel\get;

/**
 * The `/robots.txt` route the add-on registers: the stored rules from the
 * configured global set and field, then the sitemap index line on the default site.
 */
beforeEach(function (): void {
    // Keep the globals this file saves out of the shared fixture directory
    $this->useTemporaryContent();
});

/**
 * Save a global set whose default-site variables hold the given data.
 *
 * @param  string  $handle  The global set handle.
 * @param  array<string, mixed>  $data  The default-site values.
 */
function robotsGlobal(string $handle, array $data): void
{
    // Make and save the set, then its default-site variables
    $set = GlobalSet::make($handle);
    if (! $set instanceof StatamicGlobalSet) {
        throw new RuntimeException('The global set was not made.');
    }

    $set->title(ucfirst($handle));
    $set->save();

    // Save the default site's values on it
    $site = Site::default();
    $variables = $set->makeLocalization($site instanceof StatamicSite ? $site->handle() : 'default');
    if (! $variables instanceof Variables) {
        throw new RuntimeException('The global variables were not made.');
    }

    $variables->data($data);
    $variables->save();
}

/**
 * The sitemap index URL on the default site, as the route should print it.
 *
 * @return string The absolute URL of `/sitemaps.xml`.
 */
function robotsSitemapUrl(): string
{
    // Build it from the default site's absolute URL
    $site = Site::default();
    $url = $site instanceof StatamicSite ? $site->absoluteUrl() : null;

    return rtrim(is_string($url) ? $url : '', '/').'/sitemaps.xml';
}

it('serves the stored rules, a blank line and the Sitemap line as plain text', function (): void {
    // Store two rule groups on the seo global
    robotsGlobal('seo', ['robots' => "User-agent: *\nDisallow: /cp\n\nUser-agent: GPTBot\nDisallow: /\n"]);

    // Request the route
    $response = get('/robots.txt');

    // Expect the rules, then the sitemap index line, as UTF-8 plain text
    $response->assertOk()->assertHeader('Content-Type', 'text/plain; charset=utf-8');
    expect($response->getContent())
        ->toBe("User-agent: *\nDisallow: /cp\n\nUser-agent: GPTBot\nDisallow: /\n\nSitemap: ".robotsSitemapUrl()."\n");
});

it("builds the sitemap URL from the default site's absolute URL", function (): void {
    // Give the default site an absolute URL with a trailing slash
    Site::setSites(['default' => ['name' => 'Main', 'url' => 'https://www.example.test/', 'locale' => 'en_US']]);

    // Request the route
    $response = get('/robots.txt');

    // Expect the index on that host, with one slash before the file name
    $response->assertOk();

    expect($response->getContent())->toBe("Sitemap: https://www.example.test/sitemaps.xml\n");
});

it('serves only the Sitemap line when no rules are stored', function (?array $data): void {
    // Store the seo global with no usable rules, or none at all
    if ($data !== null) {
        /** @var array<string, mixed> $data */
        robotsGlobal('seo', $data);
    }

    // Request the route
    $response = get('/robots.txt');

    // Expect the sitemap index line alone
    $response->assertOk();

    expect($response->getContent())->toBe('Sitemap: '.robotsSitemapUrl()."\n");
})->with([
    'no global set' => [null],
    'no robots value' => [['title' => 'SEO']],
    'blank robots value' => [['robots' => "  \n "]],
    'non-string robots value' => [['robots' => ['User-agent: *']]],
]);

it('reads the global set and field the config names', function (): void {
    // Store rules on the default handles and on two others
    robotsGlobal('seo', ['robots' => 'User-agent: default']);
    robotsGlobal('crawlers', ['robots' => 'User-agent: wrong-field', 'rules' => 'User-agent: configured']);
    config(['aether-seo.robots.txt_global' => 'crawlers', 'aether-seo.robots.txt_field' => 'rules']);

    // Request the route
    $response = get('/robots.txt');

    // Expect the configured global's configured field
    expect($response->getContent())->toBe("User-agent: configured\n\nSitemap: ".robotsSitemapUrl()."\n");
});

it('falls back to the default handles when the config names none', function (mixed $handle): void {
    // Store rules on the default handles and blank the configured ones
    robotsGlobal('seo', ['robots' => 'User-agent: *']);
    config(['aether-seo.robots.txt_global' => $handle, 'aether-seo.robots.txt_field' => $handle]);

    // Request the route
    $response = get('/robots.txt');

    // Expect the seo global's robots field
    expect($response->getContent())->toBe("User-agent: *\n\nSitemap: ".robotsSitemapUrl()."\n");
})->with(['empty' => [''], 'null' => [null], 'not a string' => [['seo']]]);

it('leaves the Sitemap line out when the config turns it off', function (): void {
    // Store rules and turn the sitemap line off
    robotsGlobal('seo', ['robots' => 'User-agent: *']);
    config(['aether-seo.robots.txt_sitemap' => false]);

    // Request the route
    $response = get('/robots.txt');

    // Expect the rules alone
    expect($response->getContent())->toBe("User-agent: *\n");
});

it("registers the route under its own name, for the add-on's controller", function (): void {
    // Look the route up by name
    $route = Route::getRoutes()->getByName('aether-seo.robots');

    // Expect the GET robots.txt route on the add-on's controller
    expect($route)->not->toBeNull()
        ->and($route?->uri())->toBe('robots.txt')
        ->and($route?->methods())->toContain('GET')
        ->and($route?->getActionName())->toBe(RobotsController::class);
});

/**
 * Rebuild the routes as a host boots: the host's own routes first, then
 * Statamic's web routes, where the add-on registers its own.
 *
 * @param  Closure(): void  $host  Registers the host's routes.
 */
function robotsReloadRoutes(Closure $host): void
{
    // Start from an empty route collection, add the host's, then Statamic's add-on web routes
    Route::setRoutes(new RouteCollection);
    $host();
    Route::middleware('web')->group(static function (): void {
        Statamic::additionalWebRoutes();
    });
    Route::getRoutes()->refreshNameLookups();
}

/**
 * The paths of every registered GET route.
 *
 * @return list<string> The route paths.
 */
function robotsGetUris(): array
{
    // Read each GET route's path
    $uris = [];
    foreach (Route::getRoutes()->get('GET') as $route) {
        $uris[] = $route->uri();
    }

    return $uris;
}

it('lets a host route for /robots.txt take precedence', function (): void {
    // Load the routes with a host that serves robots.txt itself
    robotsReloadRoutes(static function (): void {
        Route::get('robots.txt', static fn (): string => 'host robots')->name('host.robots');
    });

    // Request the path
    $response = get('/robots.txt');

    // Expect the host's body, and no add-on route registered
    $response->assertOk();
    expect($response->getContent())->toBe('host robots')
        ->and(Route::getRoutes()->getByName('aether-seo.robots'))->toBeNull()
        ->and(Route::getRoutes()->getByName('host.robots'))->not->toBeNull();
});

it('registers its route when the host serves other paths only', function (): void {
    // Load the routes with a host that serves an unrelated path
    robotsReloadRoutes(static function (): void {
        Route::get('robots', static fn (): string => 'not robots.txt');
    });

    // Expect the add-on's route beside the host's
    expect(Route::getRoutes()->getByName('aether-seo.robots'))->not->toBeNull()
        ->and(robotsGetUris())->toContain('robots')->toContain('robots.txt');
});

it('registers no route when the config turns it off', function (): void {
    // Turn the route off and load the routes with a host that serves nothing
    config(['aether-seo.robots.txt_route' => false]);
    robotsReloadRoutes(static function (): void {});

    // Expect nothing on the path
    expect(Route::getRoutes()->getByName('aether-seo.robots'))->toBeNull()
        ->and(robotsGetUris())->not->toContain('robots.txt');
});

it('builds the sitemap URL with one slash on a site whose URL is the root', function (): void {
    // Give the default site the root as its URL
    Site::setSites(['default' => ['name' => 'Main', 'url' => '/', 'locale' => 'en_US']]);

    // Request the route
    $response = get('/robots.txt');

    // Expect one slash before the file name
    expect($response->getContent())->toBe('Sitemap: '.url('/').'/sitemaps.xml'."\n")
        ->and($response->getContent())->not->toContain('//sitemaps.xml');
});

it('builds the sitemap URL with one slash when the host enforces trailing slashes', function (): void {
    // Enforce trailing slashes, which persist in the worker until reset
    URL::enforceTrailingSlashes();
    $this->beforeApplicationDestroyed(static function (): void {
        URL::enforceTrailingSlashes(false);
    });
    Site::setSites(['default' => ['name' => 'Main', 'url' => 'https://www.example.test', 'locale' => 'en_US']]);

    // Request the route
    $response = get('/robots.txt');

    // Expect one slash before the file name
    expect($response->getContent())->toBe("Sitemap: https://www.example.test/sitemaps.xml\n");
});

it('includes the Sitemap line when the config leaves the setting out', function (): void {
    // Drop the setting from the config
    $robots = config('aether-seo.robots');
    if (! is_array($robots) || ! array_key_exists('txt_sitemap', $robots)) {
        throw new RuntimeException('The robots config has no txt_sitemap setting to drop.');
    }

    unset($robots['txt_sitemap']);
    config(['aether-seo.robots' => $robots]);

    // Request the route
    $response = get('/robots.txt');

    // Expect the Sitemap line
    expect($response->getContent())->toStartWith('Sitemap: ');
});
