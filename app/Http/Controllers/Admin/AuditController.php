<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\Admin\AdminAuditResource;
use App\Models\Company;
use App\Models\Raffle;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use OwenIt\Auditing\Models\Audit;

class AuditController extends Controller
{
    private const PER_PAGE = 30;

    /**
     * Show the audit trail of the whole platform, newest first, which is what the Admin reads to know who changed an account or corrected
     * a raffle. It can be narrowed to the accounts or to the raffles. Only the Admin reaches it.
     *
     * @param \Illuminate\Http\Request $request
     *
     * @return \Inertia\Response
     */
    public function index(Request $request): Response
    {
        $kind = in_array($request->query('kind'), ['company', 'raffle'], true) ? (string) $request->query('kind') : null;

        $audits = Audit::query()
            ->with([
                'user',
                'auditable' => fn (MorphTo $morph) => $morph->morphWith([Raffle::class => ['company']]),
            ])
            ->when($kind === 'company', fn ($query) => $query->where('auditable_type', (new Company())->getMorphClass()))
            ->when($kind === 'raffle', fn ($query) => $query->where('auditable_type', (new Raffle())->getMorphClass()))
            ->latest('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        return Inertia::render('admin/audits', [
            'audits' => AdminAuditResource::collection($audits->getCollection())->resolve(),
            'pagination' => [
                'current_page' => $audits->currentPage(),
                'last_page' => $audits->lastPage(),
                'previous_url' => $audits->previousPageUrl(),
                'next_url' => $audits->nextPageUrl(),
            ],
            'filter' => ['kind' => $kind],
        ]);
    }
}
