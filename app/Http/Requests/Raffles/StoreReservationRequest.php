<?php

namespace App\Http\Requests\Raffles;

use App\Contracts\ProvidesDto;
use App\DTOs\Tickets\ReserveNumbersDto;
use App\Models\Raffle;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StoreReservationRequest extends FormRequest implements ProvidesDto
{
    /**
     * Determine whether the visitor can reserve. Anyone can, because the purchase needs no account.
     *
     * @return bool
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request. A raffle of fixed numbers is reserved by the numbers
     * and one of quotas by the quantity, and the action checks which one the raffle needs. The phone is optional
     * and may be typed with brackets and dashes.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'buyer_name' => ['required', 'string', 'max:100'],
            'buyer_email' => ['required', 'email', 'max:255'],
            'buyer_phone' => ['nullable', 'string', 'max:20', $this->phoneHasAnAreaCode(...)],
            'numbers' => ['nullable', 'array', 'max:'.Raffle::MAX_FIXED_NUMBERS],
            'numbers.*' => ['integer', 'min:0'],
            'quantity' => ['nullable', 'integer', 'min:1', 'max:'.Raffle::MAX_TOTAL_NUMBERS],
        ];
    }

    /**
     * Build the DTO that the reserve numbers action receives.
     *
     * @return \App\DTOs\Tickets\ReserveNumbersDto
     */
    public function getDto(): ReserveNumbersDto
    {
        return ReserveNumbersDto::from($this->validated());
    }

    /**
     * Fail the validation when the phone has too few or too many digits for a Brazilian number with its
     * area code, with or without the country code.
     *
     * @param string $attribute
     * @param mixed $value
     * @param \Closure $fail
     *
     * @return void
     */
    private function phoneHasAnAreaCode(string $attribute, mixed $value, Closure $fail): void
    {
        $digits = strlen((string) preg_replace('/\D/', '', (string) $value));

        if ($digits < 10 || $digits > 13) {
            $fail('tickets.invalid_phone')->translate();
        }
    }
}
