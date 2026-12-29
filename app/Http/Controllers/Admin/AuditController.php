<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\AuditFilterRequest;
use App\Http\Resources\Admin\AdminAuditResource;
use App\Models\Company;
use App\Models\Purchase;
use App\Models\Raffle;
use App\Models\ReceivingAccount;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;
use OwenIt\Auditing\Models\Audit;

class AuditController extends Controller
{
    private const PER_PAGE = 30;

    /**
     * Show the audit trail of the whole platform, newest first, which is what the Admin reads to know who changed an account, corrected a raffle,
     * confirmed or gave back a payment or changed where the money goes. It can be narrowed to one kind of subject, to the person who did it, by
     * a part of the name or of the e-mail, and to a period of days. Only the Admin reaches it.
     *
     * @param \App\Http\Requests\Admin\AuditFilterRequest $request
     *
     * @return \Inertia\Response
     */
    public function index(AuditFilterRequest $request): Response
    {
        $filter = $request->validated();
        $kind = $filter['kind'] ?? null;
        $search = trim((string) ($filter['q'] ?? ''));
        $from = $filter['from'] ?? null;
        $to = $filter['to'] ?? null;

        $audits = Audit::query()
            ->with([
                'user',
                'auditable' => fn (MorphTo $morph) => $morph->morphWith([
                    Raffle::class => ['company'],
                    Purchase::class => ['raffle.company'],
                    ReceivingAccount::class => ['company'],
                ]),
            ])
            ->when($kind !== null, fn (Builder $query) => $query->where('auditable_type', $this->morphClassOf($kind)))
            ->when($search !== '', fn (Builder $query) => $query->whereHasMorph('user', [User::class], fn (Builder $user) => $user
                ->where('name', 'like', $this->contains($search))
                ->orWhere('email', 'like', $this->contains($search))))
            ->when($from !== null, fn (Builder $query) => $query->where('created_at', '>=', Carbon::parse($from)->startOfDay()))
            ->when($to !== null, fn (Builder $query) => $query->where('created_at', '<=', Carbon::parse($to)->endOfDay()))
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
            'filter' => ['kind' => $kind, 'q' => $search, 'from' => $from, 'to' => $to],
            'kinds' => array_map(fn (string $value): array => ['value' => $value, 'label' => __('admin.audit.kinds.'.$value)], AuditFilterRequest::KINDS),
        ]);
    }

    /**
     * Get the name that the audits keep for a kind of subject.
     *
     * @param string $kind
     *
     * @return string
     */
    private function morphClassOf(string $kind): string
    {
        return (match ($kind) {
            'company' => new Company(),
            'raffle' => new Raffle(),
            'purchase' => new Purchase(),
            default => new ReceivingAccount(),
        })->getMorphClass();
    }

    /**
     * Wrap a part of a name or an e-mail so it matches anywhere, taking away the characters that mean something to the search.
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
