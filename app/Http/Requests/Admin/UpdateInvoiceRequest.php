<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class UpdateInvoiceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'additional_fee' => ['required', 'numeric', 'min:0'],
            'additional_note' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
