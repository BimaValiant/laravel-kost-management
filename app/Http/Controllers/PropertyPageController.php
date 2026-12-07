<?php

namespace App\Http\Controllers;

use App\Models\Property;
use App\Models\Room;
use Illuminate\View\View;

class PropertyPageController extends Controller
{
    public function show(Property $property): View
    {
        $property->load([
            'rooms' => fn ($query) => $query->with('photos')->orderBy('room_number'),
        ]);

        return view('public.properties.show', [
            'property' => $property,
            'rooms' => $property->rooms,
            'availableRooms' => $property->rooms->where('status', Room::STATUS_AVAILABLE)->values(),
        ]);
    }
}
