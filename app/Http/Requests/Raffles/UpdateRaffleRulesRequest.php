<?php

namespace App\Http\Requests\Raffles;

use App\Contracts\ProvidesDto;
use App\DTOs\Raffles\RaffleRulesDto;
use App\Models\Raffle;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UpdateRaffleRulesRequest extends FormRequest implements ProvidesDto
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
     * Get the validation rules that apply to the request. The limit of reservations is checked against
     * the quantity of numbers by the action, because that depends on the current state of the raffle.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'reservation_expiry_hours' => [
                'required',
                'integer',
                'min:'.Raffle::MIN_RESERVATION_EXPIRY_HOURS,
                'max:'.Raffle::MAX_RESERVATION_EXPIRY_HOURS,
            ],
            'max_simultaneous_reservations' => ['required', 'integer', 'min:1'],
            'expected_draw_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:today'],
            'is_listed' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * Build the DTO that the update rules action receives.
     *
     * @return \App\DTOs\Raffles\RaffleRulesDto
     */
    public function getDto(): RaffleRulesDto
    {
        return RaffleRulesDto::from($this->validated());
    }
}
