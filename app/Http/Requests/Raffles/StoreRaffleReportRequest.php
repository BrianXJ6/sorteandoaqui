<?php

namespace App\Http\Requests\Raffles;

use App\Contracts\ProvidesDto;
use App\DTOs\Raffles\RaffleReportDto;
use App\Enums\Raffles\ReportReason;
use App\Models\RaffleReport;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreRaffleReportRequest extends FormRequest implements ProvidesDto
{
    /**
     * Determine if the user is authorized to make this request: anyone can report, with no account.
     *
     * @return bool
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request. The e-mail is optional.
     *
     * @return array<string, array<int, ValidationRule|string>>
     */
    public function rules(): array
    {
        return [
            'reason' => ['required', Rule::enum(ReportReason::class)],
            'message' => ['required', 'string', 'min:'.RaffleReport::MESSAGE_MIN_LENGTH, 'max:'.RaffleReport::MESSAGE_MAX_LENGTH],
            'reporter_email' => ['nullable', 'email', 'max:120'],
        ];
    }

    /**
     * Build the DTO of the report from the validated input.
     *
     * @return \App\DTOs\Raffles\RaffleReportDto
     */
    public function getDto(): RaffleReportDto
    {
        return new RaffleReportDto(
            ReportReason::from($this->validated('reason')),
            $this->validated('message'),
            $this->validated('reporter_email'),
        );
    }
}
