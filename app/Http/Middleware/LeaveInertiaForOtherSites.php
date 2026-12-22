<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Approving an MCP client ends with a redirect back to it, on another site. The
 * browser will not let an Inertia request follow one there, so make it a full
 * page visit instead.
 */
class LeaveInertiaForOtherSites
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $location = $response->headers->get('Location');

        if (! $request->inertia() || ! $response->isRedirection() || $location === null) {
            return $response;
        }

        return str_starts_with($location, $request->getSchemeAndHttpHost().'/')
            ? $response
            : Inertia::location($location);
    }
}
