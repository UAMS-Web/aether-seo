<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Seo\Http;

use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Statamic\Contracts\Assets\Asset;
use Statamic\Facades\AssetContainer;
use Statamic\Facades\Glide;
use Statamic\Http\Controllers\GlideController;
use Statamic\Support\Str;
use UAMSWeb\Aether\Seo\Robots\FileRobots;

/**
 * Adds the `X-Robots-Tag` header to a resized image the application sends.
 *
 * The web server rule covers the files it serves itself; a Glide image is made
 * and sent by the application, so the rule never sees it.
 */
final class NoindexFileResponse
{
    /**
     * Add the header when the response is a resized image of a covered file.
     *
     * @param  RequestHandled  $event  The handled request and its response.
     */
    public function handle(RequestHandled $event): void
    {
        $route = $event->request->route();
        if (! $route instanceof Route || $route->getControllerClass() !== GlideController::class) {
            return;
        }

        $path = self::sourcePath($route, $event->request);
        if ($path !== null && ($event->response->isSuccessful() || $event->response->getStatusCode() === 304) && FileRobots::covers($path)) {
            $event->response->headers->set(FileRobots::HEADER, 'noindex, nofollow');
        }
    }

    /**
     * The public path of the file a Glide request resizes.
     *
     * @param  Route  $route  The matched Glide route.
     * @param  Request  $request  The request, for the path of a hybrid-cached image.
     * @return string|null The path, or null for a remote image or a request that names no asset.
     */
    private static function sourcePath(Route $route, Request $request): ?string
    {
        // An asset request names its container and path, encoded, in the first parameter
        if ($route->getActionMethod() === 'generateByAsset') {
            $encoded = $route->parameter('container');
            $decoded = is_string($encoded) ? Str::fromBase64Url($encoded) : null;
            [$handle, $path] = explode('/', is_string($decoded) ? $decoded : '', 2) + ['', ''];
            $asset = AssetContainer::find($handle)?->asset($path);
            if (! $asset instanceof Asset) {
                return null;
            }

            // A container with no public URL gives an empty path, which only the every-site rule covers
            $url = (string) parse_url((string) $asset->url(), PHP_URL_PATH);

            // In a subdirectory install the folders are still named from the application's own URL
            $base = $request->getBasePath().'/';

            return str_starts_with($url, $base) ? substr($url, strlen($base)) : $url;
        }

        // A path request names a public file; a remote image has no path parameter
        $path = $route->parameter('path');
        if ($route->getActionMethod() !== 'generateByPath' || ! is_string($path)) {
            return null;
        }

        // Under hybrid caching the URL is the cached file's own, so it is judged as that file is
        return Glide::isUsingHybridCaching() ? $request->getPathInfo() : $path;
    }
}
