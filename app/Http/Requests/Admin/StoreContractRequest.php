<?php

namespace App\Http\Requests\Admin;

use App\Models\Contract;
use App\Models\User;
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
        // When an existing tenant account is selected, the account data is
        // reused as-is. The new-account fields (and their unique email check)
        // only apply when the admin creates a fresh account.
        $linkingExistingTenant = $this->filled('user_id');

        return [
            'user_id' => [
                'nullable',
                'integer',
                Rule::exists('users', 'id')->where(
                    fn ($query) => $query->where('role', User::ROLE_TENANT)
                ),
            ],
            'name' => $linkingExistingTenant
                ? ['nullable', 'string', 'max:255']
                : ['required', 'string', 'max:255'],
            'email' => $linkingExistingTenant
                ? ['nullable', 'email', 'max:255']
                : ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => $linkingExistingTenant
                ? ['nullable', 'string', 'min:8']
                : ['required', 'string', 'min:8'],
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
