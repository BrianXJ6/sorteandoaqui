<?php

namespace App\Http\Requests\Admin;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AuditFilterRequest extends FormRequest
{
    /**
     * The kinds of subject that the trail can be narrowed to.
     */
    public const KINDS = ['company', 'raffle', 'purchase', 'receiving_account'];

    /**
     * Determine if the user is authorized to make this request: the route already lets only the Admin in.
     *
     * @return bool
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request: a kind, a part of the name or e-mail of the person, and a period of days that cannot end
     * before it starts.
     *
     * @return array<string, array<int, ValidationRule|string>>
     */
    public function rules(): array
    {
        return [
            'kind' => ['nullable', Rule::in(self::KINDS)],
            'q' => ['nullable', 'string', 'max:100'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ];
    }
}
