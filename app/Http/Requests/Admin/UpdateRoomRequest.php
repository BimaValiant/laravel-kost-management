<?php

namespace App\Http\Requests\Admin;

use App\Models\Room;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateRoomRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $propertyId = $this->route('property')->id;
        $roomId = $this->route('room')->id;

        return [
            'room_number' => [
                'required', 'string', 'max:20',
                Rule::unique('rooms', 'room_number')
                    ->where(fn ($query) => $query->where('property_id', $propertyId))
                    ->ignore($roomId),
            ],
            'type' => ['required', 'string', 'max:50'],
            'price_monthly' => ['required', 'numeric', 'min:0'],
            'facilities' => ['nullable', 'array'],
            'facilities.*' => ['string', 'max:50'],
            'status' => ['required', Rule::in(Room::STATUSES)],
        ];
    }
}
