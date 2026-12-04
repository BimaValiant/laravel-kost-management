<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class UpdateContractRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after:start_date'],
            'due_day' => ['required', 'integer', 'min:1', 'max:31'],
            'rent_amount' => ['sometimes', 'required', 'numeric', 'min:0'],
            'ktp_photo' => ['nullable', 'file', 'image', 'max:2048'],
            'emergency_contact' => ['required', 'string', 'max:255'],
        ];
    }
}
