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
            'room_id' => ['sometimes', 'required', 'integer', 'exists:rooms,id'],
            'due_day' => ['required', 'integer', 'min:1', 'max:31'],
            // monthly_rent adalah nama baru; rent_amount tetap diterima agar
            // form/klien lama tidak langsung rusak.
            'monthly_rent' => ['sometimes', 'required', 'numeric', 'min:0'],
            'rent_amount' => ['sometimes', 'required', 'numeric', 'min:0'],
            'price_change_reason' => ['nullable', 'string', 'max:255'],
            'effective_date' => ['nullable', 'date'],
            'ktp_photo' => ['nullable', 'file', 'image', 'max:2048'],
            'emergency_contact' => ['required', 'string', 'max:255'],
        ];
    }
}
