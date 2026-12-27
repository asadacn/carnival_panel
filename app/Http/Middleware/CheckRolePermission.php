<?php

namespace App\Http\Middleware;

use App\Support\Roles;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Checks the signed-in user's role against the permission the current route
 * needs (config/roles.php). Deactivated users are signed out.
 */
class CheckRolePermission
{
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();
        if (!$user) {
            return $next($request);
        }

        if (!Roles::isActive($user)) {
            Auth::guard()->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            $message = 'Your account has been turned off. Ask an admin to turn it back on.';
            if ($request->expectsJson()) {
                return response()->json(['message' => $message], 401);
            }

            return redirect()->route('login')->withErrors(['email' => $message]);
        }

        $permission = Roles::permissionForRoute(optional($request->route())->getName());
        if ($permission !== null && !Roles::allows($user, $permission)) {
            $message = 'Your role (' . Roles::label($user->role ?? null) . ') does not have access to this page.';
            if ($request->expectsJson() || $request->ajax()) {
                return response()->json(['success' => false, 'message' => $message], 403);
            }

            // sign-in and the installed app open the dashboard for everyone: take them to their own page
            if ($request->routeIs('dashboard')) {
                $request->session()->reflash();

                return redirect()->route(Roles::homeRoute($user));
            }

            abort(403, $message);
        }

        return $next($request);
    }
}
