<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserHasInternalRole
{
    /**
     * Keep an internal area of the platform to the people who have one of the roles that the route lists, such as
     * "admin" or "support,admin". Anyone else gets a not found, so the area does not even show that it exists, and a guest
     * never gets here because the sign in comes before this check.
     *
     * @param \Illuminate\Http\Request $request
     * @param \Closure $next
     * @param string ...$roles
     *
     * @return \Symfony\Component\HttpFoundation\Response
     */
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        abort_unless($request->user()?->hasAnyRole($roles), Response::HTTP_NOT_FOUND);

        return $next($request);
    }
}
