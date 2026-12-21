<?php

namespace App\Http\Controllers\Raffles;

use App\Enums\Raffles\RaffleStatus;
use App\Enums\Tickets\PurchaseStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\Tickets\OrganizerPurchaseResource;
use App\Models\Company;
use App\Models\Raffle;
use App\Services\Qr\QrCodeSvgGenerator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class RaffleSalesController extends Controller
{
    /**
     * How many purchases are listed in each page.
     */
    private const PER_PAGE = 25;

    /**
     * Show the organizer how a raffle is going, in three areas: the link to share with its QR code, the progress
     * with the money collected and how many payments wait to be checked, and the list of the purchases with the
     * contact of each buyer. The list can be narrowed to one status, which is how the payments to check are found.
     *
     * @param \Illuminate\Http\Request $request
     * @param \App\Models\Company $company
     * @param \App\Models\Raffle $raffle
     * @param \App\Services\Qr\QrCodeSvgGenerator $qrCode
     *
     * @return \Inertia\Response
     */
    public function index(Request $request, Company $company, Raffle $raffle, QrCodeSvgGenerator $qrCode): Response
    {
        Gate::authorize('view', $raffle);

        $filter = PurchaseStatus::tryFrom((string) $request->query('status'));
        $publicUrl = $raffle->status === RaffleStatus::Active ? route('raffles.public', $raffle->slug) : null;

        $purchases = $raffle->purchases()
            ->with(['tickets', 'raffle'])
            ->when($filter, fn ($query) => $query->where('status', $filter))
            ->latest('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        return Inertia::render('raffles/sales', [
            'company' => $company->only(['name', 'slug']),
            'raffle' => [
                ...$raffle->only(['id', 'prize_name']),
                'is_on_sale' => $publicUrl !== null,
                'public_url' => $publicUrl,
                'qr_svg' => $publicUrl === null ? null : $qrCode->generate($publicUrl),
            ],
            'progress' => $raffle->total_numbers === null ? null : [
                ...$raffle->availability(),
                'percent_sold' => intdiv($raffle->availability()['sold'] * 100, $raffle->total_numbers),
                'collected' => Raffle::formatReais((int) $raffle->purchases()->where('status', PurchaseStatus::Paid)->sum('amount_cents')),
                'to_check' => $raffle->purchases()->where('status', PurchaseStatus::UnderReview)->count(),
            ],
            'purchases' => OrganizerPurchaseResource::collection($purchases->getCollection())->resolve(),
            'pagination' => [
                'current_page' => $purchases->currentPage(),
                'last_page' => $purchases->lastPage(),
                'previous_url' => $purchases->previousPageUrl(),
                'next_url' => $purchases->nextPageUrl(),
            ],
            'filter' => $filter?->value,
        ]);
    }
}
