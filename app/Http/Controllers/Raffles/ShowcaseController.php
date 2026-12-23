<?php

namespace App\Http\Controllers\Raffles;

use App\Enums\Companies\CompanyStatus;
use App\Enums\Raffles\RaffleStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\Raffles\ShowcaseRaffleResource;
use App\Models\Raffle;
use Illuminate\Database\Eloquent\Builder;
use Inertia\Inertia;
use Inertia\Response;

class ShowcaseController extends Controller
{
    /**
     * How many raffles the showcase shows at a time.
     */
    private const PER_PAGE = 12;

    /**
     * Show the public showcase: the raffles that are on sale, newest first, so people can see what is happening on the platform. A
     * raffle appears only if its organizer left it listed and its account can operate, so one that was suspended or blocked is
     * not offered. It is open to anyone and shows nothing about the buyers.
     *
     * @return \Inertia\Response
     */
    public function __invoke(): Response
    {
        $raffles = Raffle::query()
            ->where('status', RaffleStatus::Active)
            ->where('is_listed', true)
            ->whereHas('company', fn (Builder $company) => $company->where('status', CompanyStatus::Active))
            ->with('company')
            ->latest('published_at')
            ->latest('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        return Inertia::render('raffles/showcase', [
            'raffles' => ShowcaseRaffleResource::collection($raffles->getCollection())->resolve(),
            'pagination' => [
                'current_page' => $raffles->currentPage(),
                'last_page' => $raffles->lastPage(),
                'previous_url' => $raffles->previousPageUrl(),
                'next_url' => $raffles->nextPageUrl(),
            ],
        ]);
    }
}
