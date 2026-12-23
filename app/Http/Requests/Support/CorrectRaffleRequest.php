<?php

namespace App\Http\Requests\Support;

use App\Contracts\ProvidesDto;
use App\DTOs\Raffles\RaffleCorrectionDto;
use App\Models\Raffle;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class CorrectRaffleRequest extends FormRequest implements ProvidesDto
{
    /**
     * Determine whether the user can correct the locked fields of the raffle of the route, which only the support and the
     * Admin can.
     *
     * @return bool
     */
    public function authorize(): bool
    {
        return $this->user()->can('correct', $this->route('raffle'));
    }

    /**
     * Get the validation rules that apply to the request. They have the same limits as the form of the organizer, and whether the
     * values are allowed for a published raffle is a rule of the action.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'prize_name' => ['required', 'string', 'max:'.Raffle::PRIZE_NAME_MAX_LENGTH],
            'total_numbers' => ['required', 'integer', 'min:'.Raffle::MIN_TOTAL_NUMBERS, 'max:'.Raffle::MAX_TOTAL_NUMBERS],
            'number_price' => ['required', 'regex:/^\d{1,7}([.,]\d{1,2})?$/', $this->priceIsWithinTheLimits(...)],
            'reason' => ['required', 'string', 'max:'.Raffle::CORRECTION_REASON_MAX_LENGTH],
        ];
    }

    /**
     * Build the DTO that the correct published raffle action receives.
     *
     * @return \App\DTOs\Raffles\RaffleCorrectionDto
     */
    public function getDto(): RaffleCorrectionDto
    {
        return RaffleCorrectionDto::from([
            'prize_name' => $this->validated('prize_name'),
            'total_numbers' => $this->validated('total_numbers'),
            'number_price_cents' => Raffle::parseReais((string) $this->validated('number_price')),
            'reason' => $this->validated('reason'),
        ]);
    }

    /**
     * Fail the validation when the price of a number is outside what a raffle accepts.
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
