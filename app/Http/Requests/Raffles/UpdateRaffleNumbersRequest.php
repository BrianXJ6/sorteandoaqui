<?php

namespace App\Http\Requests\Raffles;

use App\Contracts\ProvidesDto;
use App\DTOs\Raffles\RaffleNumbersDto;
use App\Enums\Raffles\RaffleModality;
use App\Models\Raffle;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateRaffleNumbersRequest extends FormRequest implements ProvidesDto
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
     * Get the validation rules that apply to the request. The price is typed in reais, with a comma
     * or a dot, and has at most two decimal places.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'total_numbers' => ['required', 'integer', 'min:'.Raffle::MIN_TOTAL_NUMBERS, 'max:'.Raffle::MAX_TOTAL_NUMBERS],
            'number_price' => ['required', 'regex:/^\d{1,7}([.,]\d{1,2})?$/', $this->priceIsWithinTheLimits(...)],
            'modality' => ['required', Rule::enum(RaffleModality::class)],
        ];
    }

    /**
     * Build the DTO that the update numbers action receives, with the price converted to cents.
     *
     * @return \App\DTOs\Raffles\RaffleNumbersDto
     */
    public function getDto(): RaffleNumbersDto
    {
        return RaffleNumbersDto::from([
            ...$this->validated(),
            'number_price_cents' => Raffle::parseReais((string) $this->validated('number_price')),
        ]);
    }

    /**
     * Fail the validation when the price is outside the limits of a number.
     *
     * @param string $attribute
     * @param mixed $value
     * @param \Closure $fail
     *
     * @return void
     */
    private function priceIsWithinTheLimits(string $attribute, mixed $value, Closure $fail): void
    {
        $cents = Raffle::parseReais((string) $value);

        if ($cents < Raffle::MIN_NUMBER_PRICE_CENTS || $cents > Raffle::MAX_NUMBER_PRICE_CENTS) {
            $fail('raffles.number_price_out_of_range')->translate();
        }
    }
}
