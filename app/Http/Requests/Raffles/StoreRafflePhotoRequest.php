<?php

namespace App\Http\Requests\Raffles;

use App\Models\RafflePhoto;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StoreRafflePhotoRequest extends FormRequest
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
     * Get the validation rules that apply to the request. Only JPEG, PNG and WebP are accepted, checked by what the file really is and
     * not by its name, and never SVG, which can carry a script.
     *
     * @return array<string, array<int, ValidationRule|string>>
     */
    public function rules(): array
    {
        return [
            'photo' => ['required', 'file', 'mimetypes:image/jpeg,image/png,image/webp', 'max:'.RafflePhoto::MAX_SIZE_KB],
        ];
    }
}
