<?php

namespace App\Http\Controllers\Raffles;

use App\Enums\Raffles\RafflePrizeKind;
use App\Enums\Raffles\RaffleStatus;
use App\Enums\Tickets\PurchaseStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\Raffles\RaffleResultResource;
use App\Http\Resources\Tickets\OrganizerPurchaseResource;
use App\Models\Company;
use App\Models\Raffle;
use App\Models\RafflePrize;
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
        $isOnSale = $raffle->status === RaffleStatus::Active;
        $publicUrl = $raffle->isPublic() ? route('raffles.public', $raffle->slug) : null;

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
                'is_on_sale' => $isOnSale,
                'is_cancelled' => $raffle->isCancelled(),
                'cancelled_at' => $raffle->cancelled_at?->toDateString(),
                'can_cancel' => $isOnSale,
                'public_url' => $publicUrl,
                'qr_svg' => $isOnSale && $publicUrl !== null ? $qrCode->generate($publicUrl) : null,
            ],
            'result' => $raffle->isClosed() ? $this->result($request, $raffle) : null,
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

    /**
     * Describe the result for the organizer: what the public sees, but with the winner in full, since only the company
     * can contact them to deliver the prize.
     *
     * @param \Illuminate\Http\Request $request
     * @param \App\Models\Raffle $raffle
     *
     * @return array<string, mixed>
     */
    private function result(Request $request, Raffle $raffle): array
    {
        $winner = $raffle->loadMissing('winnerPurchase')->winnerPurchase;

        return [
            ...RaffleResultResource::make($raffle)->resolve($request),
            'winner' => [
                'name' => $winner->buyer_name,
                'email' => $winner->buyer_email,
                'phone' => $winner->buyer_phone,
            ],
            'extra_prizes' => $raffle->extraPrizes()->with('winnerPurchase')->orderBy('id')->get()
                ->map(fn (RafflePrize $prize): array => [
                    'label' => $prize->kind === RafflePrizeKind::BonusNumber
                        ? __('raffles.sales.bonus_label', ['number' => $raffle->formatNumber((int) $prize->number)])
                        : __('raffles.sales.ranking_label', ['position' => $prize->position]),
                    'name' => $prize->name,
                    'winner' => $prize->winnerPurchase === null ? null : [
                        'name' => $prize->winnerPurchase->buyer_name,
                        'email' => $prize->winnerPurchase->buyer_email,
                        'phone' => $prize->winnerPurchase->buyer_phone,
                    ],
                ])
                ->all(),
        ];
    }
}
