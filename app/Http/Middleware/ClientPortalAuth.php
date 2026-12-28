<?php

namespace App\Http\Middleware;

use App\Services\ClientPortal;
use Closure;

/** Client portal pages: only for a phone that is signed in and still belongs to a client. */
class ClientPortalAuth
{
    private $portal;

    public function __construct(ClientPortal $portal)
    {
        $this->portal = $portal;
    }

    public function handle($request, Closure $next)
    {
        $phone = $this->portal->phone($request);
        $clients = $phone ? $this->portal->clients($phone) : collect();
        if ($clients->isEmpty()) {
            $this->portal->forget();

            return redirect()->route('portal.login');
        }
        $request->attributes->set('portal_phone', $phone);
        $request->attributes->set('portal_clients', $clients);

        $response = $next($request);
        // phones are shared: the back button must not show bills after signing out
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }
}
