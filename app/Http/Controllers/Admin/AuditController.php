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
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Inertia\Response;
use OwenIt\Auditing\Models\Audit;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AuditController extends Controller
{
    private const PER_PAGE = 30;

    /**
     * The most rows that one download carries. The trail only grows, so a file must have a ceiling, and the filters narrow it.
     */
    public const EXPORT_LIMIT = 10_000;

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

        $audits = $this->filtered($filter)->paginate(self::PER_PAGE)->withQueryString();

        return Inertia::render('admin/audits', [
            'audits' => AdminAuditResource::collection($audits->getCollection())->resolve(),
            'pagination' => [
                'current_page' => $audits->currentPage(),
                'last_page' => $audits->lastPage(),
                'previous_url' => $audits->previousPageUrl(),
                'next_url' => $audits->nextPageUrl(),
            ],
            'filter' => [
                'kind' => $filter['kind'] ?? null,
                'q' => trim((string) ($filter['q'] ?? '')),
                'from' => $filter['from'] ?? null,
                'to' => $filter['to'] ?? null,
            ],
            'kinds' => array_map(fn (string $value): array => ['value' => $value, 'label' => __('admin.audit.kinds.'.$value)], AuditFilterRequest::KINDS),
            'exportLimit' => self::EXPORT_LIMIT,
        ]);
    }

    /**
     * Download the trail that the filters of the screen select, newest first, as a spreadsheet file, up to a limit of rows. It carries what the screen
     * carries and nothing more: never the address or the browser of the person, and never who bought. Every cell that a spreadsheet could read as a
     * formula is neutralized, since the names in it were typed by other people. Each download leaves a line in the log with who made it, how many rows
     * and with which filters (only that a person was searched for, never the text), because the trail is how the platform answers for itself and
     * reading all of it should not go unseen.
     *
     * @param \App\Http\Requests\Admin\AuditFilterRequest $request
     *
     * @return \Symfony\Component\HttpFoundation\StreamedResponse
     */
    public function export(AuditFilterRequest $request): StreamedResponse
    {
        $filter = $request->validated();
        $rows = AdminAuditResource::collection($this->filtered($filter)->limit(self::EXPORT_LIMIT)->get())->resolve();

        Log::info('The audit trail was exported.', [
            'user_id' => $request->user()->id,
            'rows' => count($rows),
            'kind' => $filter['kind'] ?? null,
            'from' => $filter['from'] ?? null,
            'to' => $filter['to'] ?? null,
            'filtered_by_person' => trim((string) ($filter['q'] ?? '')) !== '',
        ]);

        return response()->streamDownload(function () use ($rows): void {
            $out = fopen('php://output', 'w') ?: throw new RuntimeException('The output of the download could not be opened.');
            fwrite($out, "\xEF\xBB\xBF");

            fputcsv($out, array_map(fn (string $key): string => __('admin.audit.export.'.$key), ['when', 'who', 'kind', 'event', 'subject', 'detail', 'before', 'after', 'reason']), ';', '"', '');

            foreach ($rows as $row) {
                fputcsv($out, array_map($this->safeCell(...), [
                    (string) $row['when'],
                    $row['who'] ?? __('admin.audit.system'),
                    __('admin.audit.kinds.'.$row['kind']),
                    $row['event'],
                    $row['subject']['name'],
                    (string) $row['subject']['detail'],
                    $row['before'] ? json_encode($row['before'], JSON_UNESCAPED_UNICODE) : '',
                    $row['after'] ? json_encode($row['after'], JSON_UNESCAPED_UNICODE) : '',
                    (string) $row['reason'],
                ]), ';', '"', '');
            }

            fclose($out);
        }, 'auditoria-'.Carbon::now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * Build the query of the trail that the filters select, with what the rows need already loaded, newest first.
     *
     * @param array<string, mixed> $filter the validated filters
     *
     * @return \Illuminate\Database\Eloquent\Builder<\OwenIt\Auditing\Models\Audit>
     */
    private function filtered(array $filter): Builder
    {
        $kind = $filter['kind'] ?? null;
        $search = trim((string) ($filter['q'] ?? ''));
        $from = $filter['from'] ?? null;
        $to = $filter['to'] ?? null;

        return Audit::query()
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
            ->latest('id');
    }

    /**
     * Make a value safe to put in a cell of a spreadsheet: one that starts with a character that a spreadsheet reads as the start of a formula
     * gets an apostrophe in front, so it is shown as text and never run.
     *
     * @param string $value
     *
     * @return string
     */
    private function safeCell(string $value): string
    {
        return preg_match('/^[=+\-@\t\r]/', $value) === 1 ? "'".$value : $value;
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
