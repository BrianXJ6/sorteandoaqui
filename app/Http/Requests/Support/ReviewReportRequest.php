<?php

namespace App\Http\Requests\Support;

use App\Contracts\ProvidesDto;
use App\DTOs\Raffles\ReportReviewDto;
use App\Enums\Raffles\ReportStatus;
use App\Models\RaffleReport;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ReviewReportRequest extends FormRequest implements ProvidesDto
{
    /**
     * Determine if the user is authorized to make this request: the route already lets only the Support and the Admin in.
     *
     * @return bool
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request. The decision is one of the two that exist, and the reason is required.
     *
     * @return array<string, array<int, ValidationRule|string>>
     */
    public function rules(): array
    {
        return [
            'decision' => ['required', Rule::in([ReportStatus::Dismissed->value, ReportStatus::Escalated->value])],
            'review_note' => ['required', 'string', 'max:'.RaffleReport::NOTE_MAX_LENGTH],
            'apply_to_raffle' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * Build the DTO of the analysis from the validated input.
     *
     * @return \App\DTOs\Raffles\ReportReviewDto
     */
    public function getDto(): ReportReviewDto
    {
        return new ReportReviewDto(ReportStatus::from($this->validated('decision')), $this->validated('review_note'));
    }
}
