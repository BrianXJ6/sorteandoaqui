<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Companies\CompanyStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\Companies\AdminCompanyResource;
use App\Models\Company;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CompanyController extends Controller
{
    /**
     * How many accounts the list shows at a time.
     */
    private const PER_PAGE = 25;

    /**
     * List the accounts of the platform for the Admin, newest first, with their status. It can be narrowed to one status,
     * and searched by the name or the slug of the account or by the e-mail of one of its members, which is how a
     * complaint about an organizer is found.
     *
     * @param \Illuminate\Http\Request $request
     *
     * @return \Inertia\Response
     */
    public function index(Request $request): Response
    {
        $status = CompanyStatus::tryFrom((string) $request->query('status'));
        $search = trim((string) $request->query('q'));

        $companies = Company::query()
            ->with('members')
            ->withCount('raffles')
            ->when($status, fn (Builder $query) => $query->where('status', $status))
            ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $inner) => $inner
                ->where('name', 'like', $this->contains($search))
                ->orWhere('slug', 'like', $this->contains($search))
                ->orWhereHas('members', fn (Builder $members) => $members->where('email', 'like', $this->contains($search)))))
            ->latest('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        return Inertia::render('admin/companies', [
            'companies' => AdminCompanyResource::collection($companies->getCollection())->resolve(),
            'pagination' => [
                'current_page' => $companies->currentPage(),
                'last_page' => $companies->lastPage(),
                'previous_url' => $companies->previousPageUrl(),
                'next_url' => $companies->nextPageUrl(),
            ],
            'filter' => ['status' => $status?->value, 'q' => $search],
            'statuses' => array_map(fn (CompanyStatus $case): array => ['value' => $case->value, 'label' => $case->label()], CompanyStatus::cases()),
        ]);
    }

    /**
     * Build the pattern of a search for text that contains the term, taking the characters that mean something to
     * the database out of it, so a percent sign typed in the search is looked for as it is.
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
