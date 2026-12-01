<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreRoomRequest;
use App\Http\Requests\Admin\UpdateRoomRequest;
use App\Models\Contract;
use App\Models\Property;
use App\Models\Room;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class RoomController extends Controller
{
    public function index(Property $property): View
    {
        return view('admin.rooms.index', [
            'property' => $property,
            'rooms' => $property->rooms()->orderBy('room_number')->get(),
        ]);
    }

    public function create(Property $property): View
    {
        return view('admin.rooms.create', [
            'property' => $property,
            'facilities' => Room::FACILITY_OPTIONS,
            'statuses' => Room::STATUSES,
        ]);
    }

    public function store(StoreRoomRequest $request, Property $property): RedirectResponse
    {
        $data = $request->validated();
        $data['facilities'] = $data['facilities'] ?? [];

        $property->rooms()->create($data);

        return redirect()->route('admin.properties.rooms.index', $property)
            ->with('success', 'Kamar berhasil ditambahkan.');
    }

    public function edit(Property $property, Room $room): View
    {
        return view('admin.rooms.edit', [
            'property' => $property,
            'room' => $room,
            'facilities' => Room::FACILITY_OPTIONS,
            'statuses' => Room::STATUSES,
        ]);
    }

    public function update(UpdateRoomRequest $request, Property $property, Room $room): RedirectResponse
    {
        $data = $request->validated();
        $data['facilities'] = $data['facilities'] ?? [];

        $room->update($data);

        return redirect()->route('admin.properties.rooms.index', $property)
            ->with('success', 'Kamar berhasil diperbarui.');
    }

    public function updateStatus(Request $request, Room $room): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(Room::STATUSES)],
        ]);

        if ($room->status === Room::STATUS_OCCUPIED
            && $data['status'] !== Room::STATUS_OCCUPIED
            && $room->contracts()->where('status', Contract::STATUS_ACTIVE)->exists()) {
            return back()->with('error', 'Kamar masih memiliki kontrak aktif. Akhiri kontrak terlebih dahulu.');
        }

        $room->update(['status' => $data['status']]);

        return back()->with('success', 'Status kamar berhasil diubah.');
    }

    public function destroy(Property $property, Room $room): RedirectResponse
    {
        if ($room->contracts()->exists()) {
            return back()->with('error', 'Kamar tidak dapat dihapus karena memiliki riwayat kontrak.');
        }

        $room->delete();

        return redirect()->route('admin.properties.rooms.index', $property)
            ->with('success', 'Kamar berhasil dihapus.');
    }
}
