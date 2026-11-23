<?php

namespace App\Http\Controllers;

use App\Services\HotspotHubService;

/**
 * Hotspot overview: one page for the whole hotspot business (clients to renew, money, router,
 * shortcuts). The other hotspot pages are reached from its tab bar.
 */
class HotspotHubController extends AppBaseController
{
    public function index(HotspotHubService $hub)
    {
        return view('hotspot.hub', $hub->summary());
    }
}
