<?php

namespace App\Http\Requests\Companies;

use App\Contracts\ProvidesDto;
use App\DTOs\Payments\CreateReceivingAccountDto;
use App\Enums\Payments\PixKeyType;
use App\Models\ReceivingAccount;
use App\Services\Pix\StaticBrCodeGenerator;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreReceivingAccountRequest extends FormRequest implements ProvidesDto
{
    /**
     * Determine whether the user can register a receiving account for the company of the route.
     *
     * @return bool
     */
    public function authorize(): bool
    {
        return $this->user()->can('create', [ReceivingAccount::class, $this->route('company')]);
    }

    /**
     * Put the Pix key in the format that is stored and sent in the BR Code, so a CPF typed with
     * dots or a phone typed with brackets is validated and saved the same way as a clean one.
     *
     * @return void
     */
    protected function prepareForValidation(): void
    {
        $type = $this->enum('pix_key_type', PixKeyType::class);

        if ($type !== null && is_string($this->input('pix_key'))) {
            $this->merge(['pix_key' => $type->normalize($this->input('pix_key'))]);
        }
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:60'],
            'pix_key_type' => ['required', Rule::enum(PixKeyType::class)],
            'pix_key' => ['required', 'string', 'max:'.PixKeyType::MAX_LENGTH, $this->pixKeyMatchesItsType(...)],
            'holder_name' => ['required', 'string', 'max:'.StaticBrCodeGenerator::MAX_NAME_LENGTH, 'regex:/\pL/u'],
            'city' => ['required', 'string', 'max:'.StaticBrCodeGenerator::MAX_CITY_LENGTH, 'regex:/\pL/u'],
            'make_default' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * Build the DTO that the create receiving account action receives.
     *
     * @return \App\DTOs\Payments\CreateReceivingAccountDto
     */
    public function getDto(): CreateReceivingAccountDto
    {
        return CreateReceivingAccountDto::from($this->validated());
    }

    /**
     * Fail the validation when the Pix key is not valid for the chosen key type.
     *
     * @param string $attribute
     * @param mixed $value
     * @param \Closure $fail
     *
     * @return void
     */
    private function pixKeyMatchesItsType(string $attribute, mixed $value, Closure $fail): void
    {
        $type = $this->enum('pix_key_type', PixKeyType::class);

        if ($type !== null && ! $type->isValid((string) $value)) {
            $fail('payments.receiving_accounts.invalid_pix_key.'.$type->value)->translate();
        }
    }
}
