<?php

namespace App\Http\Requests\Tenant;

use App\Models\TenantRequest;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreTenantRequestRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'type' => ['required', Rule::in(TenantRequest::TYPES)],
            'duration_months' => ['required_if:type,'.TenantRequest::TYPE_EXTENSION, 'nullable', 'integer', Rule::in([1, 3, 6, 12])],
            'preferred_room_id' => ['required_if:type,'.TenantRequest::TYPE_MOVE, 'nullable', 'integer', 'exists:rooms,id'],
            'reason' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'duration_months.required_if' => 'Pilih durasi perpanjangan sewa.',
            'duration_months.in' => 'Durasi perpanjangan harus 1, 3, 6, atau 12 bulan.',
            'preferred_room_id.required_if' => 'Pilih kamar tujuan untuk permintaan pindah.',
            'preferred_room_id.exists' => 'Kamar yang dipilih tidak tersedia.',
        ];
    }
}
