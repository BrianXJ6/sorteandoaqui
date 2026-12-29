<?php

namespace App\Http\Requests\Companies;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class InviteCollaboratorRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request: only the owner of the company invites.
     *
     * @return bool
     */
    public function authorize(): bool
    {
        return $this->user()->can('manageMembers', $this->route('company'));
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<int, ValidationRule|string>>
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'email', 'max:120'],
        ];
    }
}
