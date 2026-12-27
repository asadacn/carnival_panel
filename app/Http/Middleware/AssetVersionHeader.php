<?php

namespace App\Http\Middleware;

use App\Support\AssetVersion;
use Closure;

/**
 * Tells the service worker, on every page it loads, which asset version the server has now.
 * If that differs from the version the worker cached, it skips its cache for that page, so
 * the first page after a deploy already gets the new CSS and JS.
 */
class AssetVersionHeader
{
    public function handle($request, Closure $next)
    {
        $response = $next($request);

        if ($request->isMethod('GET') && !$request->ajax() && !$request->expectsJson()) {
            $response->headers->set('X-Asset-Version', AssetVersion::current());
        }

        return $response;
    }
}
