<?php

namespace App\Http\Controllers;

use App\Support\AssetVersion;

class ServiceWorkerController extends Controller
{
    /** /sw.js: served from the site root so it covers the whole panel. Needs no login or session. */
    public function __invoke()
    {
        return response()
            ->view('pwa.sw', ['version' => AssetVersion::current(), 'folders' => AssetVersion::FOLDERS])
            ->header('Content-Type', 'application/javascript; charset=utf-8')
            ->header('Cache-Control', 'no-cache')
            ->header('Expires', '0');
    }
}
