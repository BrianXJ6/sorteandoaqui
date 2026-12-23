<?php

namespace App\Http\Requests\Admin;

use App\Contracts\ProvidesDto;
use App\DTOs\Companies\CompanyStatusChangeDto;
use App\Enums\Companies\CompanyStatus;
use App\Models\Company;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ChangeCompanyStatusRequest extends FormRequest implements ProvidesDto
{
    /**
     * Determine whether the user can change the status of the account of the route, which only the Admin can.
     *
     * @return bool
     */
    public function authorize(): bool
    {
        return $this->user()->can('changeStatus', $this->route('managedCompany'));
    }

    /**
     * Get the validation rules that apply to the request. The reason is only checked here for its size, since whether it
     * is required depends on the status and is a rule of the action.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'status' => ['required', Rule::enum(CompanyStatus::class)],
            'reason' => ['nullable', 'string', 'max:'.Company::STATUS_REASON_MAX_LENGTH],
        ];
    }

    /**
     * Build the DTO that the change status action receives.
     *
     * @return \App\DTOs\Companies\CompanyStatusChangeDto
     */
    public function getDto(): CompanyStatusChangeDto
    {
        return CompanyStatusChangeDto::from($this->validated());
    }
}
