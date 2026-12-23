<?php

namespace App\Http\Middleware;

use App\Models\Company;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RememberCurrentCompany
{
    /**
     * Remember the account of the route as the last one that the person used, so signing in opens it again. It only runs after
     * the check that the account can operate, so an account that was suspended is never remembered.
     *
     * @param \Illuminate\Http\Request $request
     * @param \Closure $next
     *
     * @return \Symfony\Component\HttpFoundation\Response
     */
    public function handle(Request $request, Closure $next): Response
    {
        $company = $request->route('company');

        if ($company instanceof Company) {
            $request->user()?->rememberCompany($company);
        }

        return $next($request);
    }
}
