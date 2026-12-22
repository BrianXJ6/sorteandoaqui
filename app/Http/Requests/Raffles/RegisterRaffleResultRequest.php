<?php

namespace App\Http\Requests\Raffles;

use App\Contracts\ProvidesDto;
use App\DTOs\Raffles\RaffleResultDto;
use App\Models\Raffle;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class RegisterRaffleResultRequest extends FormRequest implements ProvidesDto
{
    /**
     * Determine whether the user can register the result of the raffle of the route.
     *
     * @return bool
     */
    public function authorize(): bool
    {
        return $this->user()->can('registerResult', $this->route('raffle'));
    }

    /**
     * Get the validation rules that apply to the request. The number only has to be a whole number that a raffle can
     * have, and the action checks that it exists in this raffle, was sold and was paid. How the draw was done is
     * optional.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'winning_number' => ['required', 'integer', 'min:0', 'max:'.(Raffle::MAX_TOTAL_NUMBERS - 1)],
            'draw_note' => ['nullable', 'string', 'max:'.Raffle::DRAW_NOTE_MAX_LENGTH],
        ];
    }

    /**
     * Build the DTO that the register result action receives.
     *
     * @return \App\DTOs\Raffles\RaffleResultDto
     */
    public function getDto(): RaffleResultDto
    {
        return RaffleResultDto::from($this->validated());
    }
}
