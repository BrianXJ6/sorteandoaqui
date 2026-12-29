<?php

namespace App\Http\Controllers\Raffles;

use App\Enums\Raffles\ReportReason;
use App\Http\Controllers\Controller;
use App\Http\Resources\Raffles\RaffleStorefrontResource;
use App\Models\Raffle;
use Inertia\Inertia;
use Inertia\Response;

class PublicRaffleController extends Controller
{
    /**
     * Show a raffle to anyone who has its link, with no login. Only a raffle that is on sale or closed is
     * public: a draft does not exist for the public, and the organizer sees it in the preview instead.
     *
     * @param \App\Models\Raffle $raffle
     *
     * @return \Inertia\Response
     */
    public function __invoke(Raffle $raffle): Response
    {
        abort_unless($raffle->isPublic(), 404);

        return Inertia::render('raffles/public', [
            'raffle' => RaffleStorefrontResource::make($raffle->load(['company', 'winnerPurchase']))->resolve(),
            'preview' => false,
            'reportReasons' => array_map(fn (ReportReason $reason): array => ['value' => $reason->value, 'label' => $reason->label()], ReportReason::cases()),
        ]);
    }
}
