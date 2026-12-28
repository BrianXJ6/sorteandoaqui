<?php

namespace App\Http\Requests\Raffles;

use App\Contracts\ProvidesDto;
use App\DTOs\Raffles\RafflePrizesDto;
use App\Enums\Raffles\BonusReveal;
use App\Models\RafflePrize;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateRafflePrizesRequest extends FormRequest implements ProvidesDto
{
    /**
     * Determine if the user is authorized to make this request: whoever can edit the raffle.
     *
     * @return bool
     */
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('raffle'));
    }

    /**
     * Drop the rows of the form that were left blank, since the screen always shows a few empty ones.
     *
     * @return void
     */
    protected function prepareForValidation(): void
    {
        $this->merge([
            'bonus' => collect((array) $this->input('bonus', []))
                ->filter(fn (mixed $row): bool => is_array($row) && (trim((string) ($row['number'] ?? '')) !== '' || trim((string) ($row['name'] ?? '')) !== ''))
                ->values()
                ->all(),
            'ranking' => collect((array) $this->input('ranking', []))
                ->filter(fn (mixed $name): bool => is_string($name) && trim($name) !== '')
                ->values()
                ->all(),
        ]);
    }

    /**
     * Get the validation rules that apply to the request. A number is typed the way the buyer sees it, so leading zeros are fine.
     *
     * @return array<string, array<int, ValidationRule|string>>
     */
    public function rules(): array
    {
        return [
            'bonus_reveal' => ['required', Rule::enum(BonusReveal::class)],
            'bonus' => ['array', 'max:'.RafflePrize::MAX_BONUS_NUMBERS],
            'bonus.*.number' => ['required', 'regex:/^\d{1,7}$/'],
            'bonus.*.name' => ['required', 'string', 'max:'.RafflePrize::NAME_MAX_LENGTH],
            'ranking' => ['array', 'max:'.RafflePrize::MAX_RANKING_PLACES],
            'ranking.*' => ['string', 'max:'.RafflePrize::NAME_MAX_LENGTH],
        ];
    }

    /**
     * Build the DTO of the extra prizes from the validated input.
     *
     * @return \App\DTOs\Raffles\RafflePrizesDto
     */
    public function getDto(): RafflePrizesDto
    {
        $data = $this->validated();

        return new RafflePrizesDto(
            bonusReveal: BonusReveal::from($data['bonus_reveal']),
            bonusNumbers: array_map(
                fn (array $row): array => ['number' => (int) $row['number'], 'name' => trim($row['name'])],
                $data['bonus'] ?? [],
            ),
            rankingPrizes: array_map(trim(...), $data['ranking'] ?? []),
        );
    }
}
