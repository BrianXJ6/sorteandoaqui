<?php

namespace App\Http\Resources\Raffles;

use App\Enums\Raffles\ReportStatus;
use App\Models\RaffleReport;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * What the Support sees of a report: what was said and about which raffle, and what was decided. The reporter e-mail is for the Support only.
 * The report must come with its raffle, the company of the raffle and the reviewer loaded.
 *
 * @property RaffleReport $resource
 */
class SupportReportResource extends JsonResource
{
    /**
     * Transform the report into a row of the queue of the Support.
     *
     * @param \Illuminate\Http\Request $request
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $report = $this->resource;

        return [
            'id' => $report->id,
            'raffle' => [
                'id' => $report->raffle->id,
                'prize_name' => $report->raffle->prize_name,
                'slug' => $report->raffle->slug,
                'status_label' => $report->raffle->status->label(),
                'company_name' => $report->raffle->company->name,
                'company_slug' => $report->raffle->company->slug,
                'company_status_label' => $report->raffle->company->status->label(),
                'open_reports' => (int) ($report->raffle->getAttributes()['open_reports_count'] ?? 0),
            ],
            'reason_label' => $report->reason->label(),
            'message' => $report->message,
            'reporter_email' => $report->reporter_email,
            'status' => $report->status->value,
            'status_label' => $report->status->label(),
            'created_at' => $report->created_at?->toIso8601String(),
            'reviewed_by' => $report->reviewer?->name,
            'reviewed_at' => $report->reviewed_at?->toIso8601String(),
            'review_note' => $report->review_note,
            'can_review' => $report->status === ReportStatus::Open,
        ];
    }
}
