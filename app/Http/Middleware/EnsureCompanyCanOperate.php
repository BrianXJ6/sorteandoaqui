<?php

namespace App\Http\Middleware;

use App\Models\Company;
use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

class EnsureCompanyCanOperate
{
    /**
     * Keep a suspended or blocked account out of the organizer's area. The company of the route was already resolved among
     * the companies of the signed-in user, so a person who is not a member never gets here, and a member of an account that
     * cannot operate sees a page with the status and the reason that the administration gave, instead of its screens, and a collaborator
     * is offered the way out of it.
     *
     * @param \Illuminate\Http\Request $request
     * @param \Closure $next
     *
     * @return \Symfony\Component\HttpFoundation\Response
     */
    public function handle(Request $request, Closure $next): Response
    {
        $company = $request->route('company');

        if (! $company instanceof Company || $company->canOperate()) {
            return $next($request);
        }

        return Inertia::render('companies/unavailable', [
            'company' => $company->only(['name', 'slug']),
            'status' => ['value' => $company->status->value, 'label' => $company->status->label()],
            'reason' => $company->status_reason,
            'canLeave' => ! $company->isOwnedBy($request->user()),
        ])->toResponse($request)->setStatusCode(Response::HTTP_FORBIDDEN);
    }
}
