<?php

namespace App\Http\Controllers;

use App\Enums\Users\InternalRole;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class LandingController extends Controller
{
    /**
     * Show the first page of the site: what the platform is, and the ways in for each kind of person, which are to sign in or create an account for
     * whoever organizes, to open the panel for whoever is signed in, to get the tickets again for whoever bought, and the internal areas only
     * for the person who has the role that opens them. It lists no raffle, since the platform does not advertise them. The internal addresses are
     * never given to a guest, and they stay protected by the roles whether the link is shown or not.
     *
     * @param \Illuminate\Http\Request $request
     *
     * @return \Inertia\Response
     */
    public function __invoke(Request $request): Response
    {
        $user = $request->user();
        $isAdmin = $user?->hasRole(InternalRole::Admin->value) ?? false;
        $isSupport = $user?->hasRole(InternalRole::Support->value) ?? false;

        return Inertia::render('landing', [
            'staff' => [
                'admin' => $isAdmin,
                'support' => $isAdmin || $isSupport,
            ],
        ]);
    }
}
