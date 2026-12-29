<?php

namespace App\Http\Controllers\Support;

use App\Enums\Raffles\RaffleStatus;
use App\Enums\Raffles\ReportStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\Raffles\SupportRaffleResource;
use App\Models\Raffle;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class RaffleController extends Controller
{
    /**
     * How many raffles the list shows at a time.
     */
    private const PER_PAGE = 25;

    /**
     * List the raffles of the platform for the support, newest first. It can be narrowed to one status and searched by the
     * name of the prize, the link of the raffle or the name of the account, which is how a complaint from an organizer is found.
     * It shows nothing financial.
     *
     * @param \Illuminate\Http\Request $request
     *
     * @return \Inertia\Response
     */
    public function index(Request $request): Response
    {
        $status = RaffleStatus::tryFrom((string) $request->query('status'));
        $search = trim((string) $request->query('q'));

        $raffles = Raffle::query()
            ->with('company')
            ->withCount(['reports as open_reports_count' => fn (Builder $query) => $query->where('status', ReportStatus::Open)])
            ->when($status, fn (Builder $query) => $query->where('status', $status))
            ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $inner) => $inner
                ->where('prize_name', 'like', $this->contains($search))
                ->orWhere('slug', 'like', $this->contains($search))
                ->orWhereHas('company', fn (Builder $company) => $company->where('name', 'like', $this->contains($search)))))
            ->latest('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        return Inertia::render('support/raffles', [
            'raffles' => SupportRaffleResource::collection($raffles->getCollection())->resolve(),
            'pagination' => [
                'current_page' => $raffles->currentPage(),
                'last_page' => $raffles->lastPage(),
                'previous_url' => $raffles->previousPageUrl(),
                'next_url' => $raffles->nextPageUrl(),
            ],
            'filter' => ['status' => $status?->value, 'q' => $search],
            'statuses' => array_map(fn (RaffleStatus $case): array => ['value' => $case->value, 'label' => $case->label()], RaffleStatus::cases()),
        ]);
    }

    /**
     * Build the pattern of a search for text that contains the term, taking the characters that mean something to the database out
     * of it, so a percent sign typed in the search is looked for as it is.
     *
     * @param string $term
     *
     * @return string
     */
    private function contains(string $term): string
    {
        return '%'.addcslashes($term, '%_\\').'%';
    }
}
