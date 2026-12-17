<?php

namespace App\Http\Requests\Raffles;

use App\Contracts\ProvidesDto;
use App\DTOs\Raffles\RaffleDetailsDto;
use App\Models\Raffle;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StoreRaffleRequest extends FormRequest implements ProvidesDto
{
    /**
     * Longest description of a raffle, in characters.
     */
    public const DESCRIPTION_MAX_LENGTH = 2000;

    /**
     * Determine whether the user can start a raffle for the company of the route.
     *
     * @return bool
     */
    public function authorize(): bool
    {
        return $this->user()->can('create', [Raffle::class, $this->route('company')]);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'prize_name' => ['required', 'string', 'max:'.Raffle::PRIZE_NAME_MAX_LENGTH],
            'description' => ['nullable', 'string', 'max:'.self::DESCRIPTION_MAX_LENGTH],
        ];
    }

    /**
     * Build the DTO that the actions of the first step receive.
     *
     * @return \App\DTOs\Raffles\RaffleDetailsDto
     */
    public function getDto(): RaffleDetailsDto
    {
        return RaffleDetailsDto::from($this->validated());
    }
}
