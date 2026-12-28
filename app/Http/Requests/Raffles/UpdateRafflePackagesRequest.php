<?php

namespace App\Http\Requests\Raffles;

use App\Contracts\ProvidesDto;
use App\DTOs\Raffles\RafflePackagesDto;
use App\Models\Raffle;
use App\Models\RafflePackage;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UpdateRafflePackagesRequest extends FormRequest implements ProvidesDto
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
            'packages' => collect((array) $this->input('packages', []))
                ->filter(fn (mixed $row): bool => is_array($row) && (trim((string) ($row['quantity'] ?? '')) !== '' || trim((string) ($row['total'] ?? '')) !== ''))
                ->values()
                ->all(),
        ]);
    }

    /**
     * Get the validation rules that apply to the request. The total value is typed in reais, with a comma, and may be left empty for a
     * package that is only a shortcut.
     *
     * @return array<string, array<int, ValidationRule|string>>
     */
    public function rules(): array
    {
        return [
            'packages' => ['array', 'max:'.RafflePackage::MAX_PACKAGES],
            'packages.*.quantity' => ['required', 'regex:/^\d{1,7}$/'],
            'packages.*.total' => ['nullable', 'regex:/^\d{1,7}([.,]\d{1,2})?$/'],
        ];
    }

    /**
     * Build the DTO of the packages from the validated input.
     *
     * @return \App\DTOs\Raffles\RafflePackagesDto
     */
    public function getDto(): RafflePackagesDto
    {
        $data = $this->validated();

        return new RafflePackagesDto(array_map(
            fn (array $row): array => [
                'quantity' => (int) $row['quantity'],
                'total_cents' => ($row['total'] ?? null) === null || trim((string) $row['total']) === '' ? null : Raffle::parseReais(trim($row['total'])),
            ],
            $data['packages'] ?? [],
        ));
    }
}
