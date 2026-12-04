<?php

namespace App\Http\Requests\Admin;

use App\Models\Contract;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreContractRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8'],
            'phone' => ['nullable', 'string', 'max:20'],
            'room_id' => ['required', 'exists:rooms,id'],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after:start_date'],
            'due_day' => ['required', 'integer', 'min:1', 'max:31'],
            'ktp_photo' => ['required', 'file', 'image', 'max:2048'],
            'emergency_contact' => ['required', 'string', 'max:255'],
            'status' => ['required', Rule::in(Contract::STATUSES)],
            'booking_id' => ['nullable', 'exists:bookings,id'],
        ];
    }
}
