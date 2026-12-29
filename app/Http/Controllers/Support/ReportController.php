<?php

namespace App\Http\Controllers\Support;

use App\Actions\Raffles\ReviewRaffleReportAction;
use App\Enums\Raffles\ReportStatus;
use App\Enums\Users\InternalRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Support\ReviewReportRequest;
use App\Http\Resources\Raffles\SupportReportResource;
use App\Models\RaffleReport;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ReportController extends Controller
{
    private const PER_PAGE = 25;

    /**
     * List the reports for the Support to analyze: the open ones first, which is the queue, or the ones with the status that was chosen,
     * the oldest on top so nobody waits forever.
     *
     * @param \Illuminate\Http\Request $request
     *
     * @return \Inertia\Response
     */
    public function index(Request $request): Response
    {
        $status = ReportStatus::tryFrom((string) $request->query('status')) ?? ReportStatus::Open;

        $reports = RaffleReport::query()
            ->with([
                'raffle' => fn ($raffle) => $raffle->withCount(['reports as open_reports_count' => fn ($query) => $query->where('status', ReportStatus::Open)]),
                'raffle.company',
                'reviewer',
            ])
            ->where('status', $status)
            ->oldest('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        return Inertia::render('support/reports', [
            'reports' => SupportReportResource::collection($reports->getCollection())->resolve(),
            'pagination' => [
                'current_page' => $reports->currentPage(),
                'last_page' => $reports->lastPage(),
                'previous_url' => $reports->previousPageUrl(),
                'next_url' => $reports->nextPageUrl(),
            ],
            'filter' => ['status' => $status->value],
            'canManageAccounts' => $request->user()->hasRole(InternalRole::Admin->value),
            'statuses' => array_map(fn (ReportStatus $case): array => ['value' => $case->value, 'label' => $case->label()], ReportStatus::cases()),
            'decisions' => [
                ['value' => ReportStatus::Dismissed->value, 'label' => __('reports.decisions.dismiss')],
                ['value' => ReportStatus::Escalated->value, 'label' => __('reports.decisions.escalate')],
            ],
        ]);
    }

    /**
     * Record the analysis of a report and go back to the queue.
     *
     * @param \App\Http\Requests\Support\ReviewReportRequest $request
     * @param \App\Models\RaffleReport $report
     * @param \App\Actions\Raffles\ReviewRaffleReportAction $reviewReport
     *
     * @return \Illuminate\Http\RedirectResponse
     */
    public function review(ReviewReportRequest $request, RaffleReport $report, ReviewRaffleReportAction $reviewReport): RedirectResponse
    {
        $reviewReport->handle($report, $request->user(), $request->getDto(), $request->boolean('apply_to_raffle'));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('reports.reviewed')]);

        return back();
    }
}
