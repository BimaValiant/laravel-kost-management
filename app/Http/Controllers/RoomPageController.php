<?php

namespace App\Http\Controllers;

use App\Models\Room;
use Illuminate\View\View;

class RoomPageController extends Controller
{
    public function show(Room $room): View
    {
        $room->load(['property', 'photos']);

        $related = Room::query()
            ->whereKeyNot($room->id)
            ->where('status', Room::STATUS_AVAILABLE)
            ->with(['property', 'photos'])
            ->orderByRaw('CASE WHEN property_id = ? THEN 0 ELSE 1 END', [$room->property_id])
            ->orderBy('price_monthly')
            ->limit(3)
            ->get();

        return view('public.rooms.show', [
            'room' => $room,
            'relatedRooms' => $related,
        ]);
    }
}
