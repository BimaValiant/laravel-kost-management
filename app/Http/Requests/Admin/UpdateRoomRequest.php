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
        $property = $this->route('property');
        $room = $this->route('room');
        $propertyId = $property?->id ?? $this->input('property_id') ?? $room?->property_id;
        $roomId = $room->id;

        $rules = [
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
            'photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'remove_photo' => ['nullable', 'boolean'],
            'photos' => ['nullable', 'array', 'max:10'],
            'photos.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'remove_photos' => ['nullable', 'array'],
            'remove_photos.*' => ['integer'],
        ];

        if (! $property) {
            $rules['property_id'] = ['required', 'exists:properties,id'];
        }

        return $rules;
    }
}
