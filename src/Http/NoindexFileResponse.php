<?php

declare(strict_types=1);

namespace UAMSWeb\Aether\Seo\Http;

use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Statamic\Facades\Asset;
use Statamic\Facades\Glide;
use Statamic\Facades\URL;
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

        // A response that carries no image, and no leave to reuse one, gets nothing
        if (! $event->response->isSuccessful() && $event->response->getStatusCode() !== 304) {
            return;
        }

        $path = self::sourcePath($route, $event->request);
        if ($path !== null && FileRobots::covers($path)) {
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
        // An asset request names its container and path, encoded, in the first parameter. The
        // image was made, so the asset is there
        if ($route->getActionMethod() === 'generateByAsset') {
            /** @var string $decoded */
            $decoded = Str::fromBase64Url($route->originalParameter('container'));
            $id = Str::replaceFirst('/', '::', $decoded);
            $asset = Asset::findOrFail($id);

            // In a subdirectory install the folders are still named from the application's own URL.
            // A container with no public URL gives `/`, which only the every-site rule covers
            return Str::chopStart(URL::makeRelative($asset->url()), $request->getBasePath());
        }

        // Only a path request has a `path` parameter; a remote image names no public file
        $path = $route->parameter('path');

        // Under hybrid caching the URL is the cached file's own, so it is judged as that file is
        return is_string($path) ? (Glide::isUsingHybridCaching() ? $request->getPathInfo() : $path) : null;
    }
}
