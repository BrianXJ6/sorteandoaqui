<?php

namespace App\Http\Requests\Raffles;

use App\Models\Company;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ChangeRaffleReceivingAccountRequest extends FormRequest
{
    /**
     * Determine whether the user can change the raffle of the route.
     *
     * @return bool
     */
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('raffle'));
    }

    /**
     * Get the validation rules that apply to the request. The account has to be one of the company of
     * the route.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $company = $this->route('company');
        assert($company instanceof Company);

        return [
            'receiving_account_id' => [
                'required',
                'integer',
                Rule::exists('receiving_accounts', 'id')->where('company_id', $company->getKey()),
            ],
        ];
    }
}
