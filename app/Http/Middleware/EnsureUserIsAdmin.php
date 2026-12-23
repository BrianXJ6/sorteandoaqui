<?php

namespace App\Http\Middleware;

use App\Enums\Users\InternalRole;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserIsAdmin
{
    /**
     * Keep the administration area to the Admin of the platform. Anyone else gets a not found, so the area does not even
     * show that it exists, and a guest never gets here because the sign in comes before this check.
     *
     * @param \Illuminate\Http\Request $request
     * @param \Closure $next
     *
     * @return \Symfony\Component\HttpFoundation\Response
     */
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless($request->user()?->hasRole(InternalRole::Admin->value), Response::HTTP_NOT_FOUND);

        return $next($request);
    }
}
