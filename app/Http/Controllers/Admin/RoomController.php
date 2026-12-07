<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreRoomRequest;
use App\Http\Requests\Admin\UpdateRoomRequest;
use App\Models\AuditLog;
use App\Models\Contract;
use App\Models\Property;
use App\Models\Room;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class RoomController extends Controller
{
    public function all(Request $request): View
    {
        $properties = Property::query()->visibleTo($request->user())->orderBy('name')->get();
        $selectedProperty = $request->integer('property_id');
        $search = trim((string) $request->string('search'));
        $status = $request->string('status')->toString();
        $visiblePropertyIds = $request->user()->accessiblePropertyIds();

        $rooms = Room::with('property')
            ->when($visiblePropertyIds !== null, fn ($query) => $query->whereIn('property_id', $visiblePropertyIds))
            ->when($selectedProperty, fn ($query) => $query->where('property_id', $selectedProperty))
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($inner) use ($search) {
                    $inner->where('room_number', 'like', "%{$search}%")
                        ->orWhere('type', 'like', "%{$search}%")
                        ->orWhereHas('property', fn ($q) => $q->where('name', 'like', "%{$search}%"));
                });
            })
            ->when(in_array($status, Room::STATUSES, true), fn ($query) => $query->where('status', $status))
            ->orderBy('room_number')
            ->paginate(20)
            ->withQueryString();

        return view('admin.rooms.index', [
            'property' => null,
            'properties' => $properties,
            'selectedProperty' => $selectedProperty,
            'search' => $search,
            'status' => $status,
            'statuses' => Room::STATUSES,
            'rooms' => $rooms,
        ]);
    }

    public function index(Request $request, Property $property): View
    {
        $search = trim((string) $request->string('search'));
        $status = $request->string('status')->toString();

        $rooms = $property->rooms()->with('property')
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($inner) use ($search) {
                    $inner->where('room_number', 'like', "%{$search}%")
                        ->orWhere('type', 'like', "%{$search}%");
                });
            })
            ->when(in_array($status, Room::STATUSES, true), fn ($query) => $query->where('status', $status))
            ->orderBy('room_number')
            ->paginate(20)
            ->withQueryString();

        return view('admin.rooms.index', [
            'property' => $property,
            'properties' => Property::query()->visibleTo($request->user())->orderBy('name')->get(),
            'selectedProperty' => $property->id,
            'search' => $search,
            'status' => $status,
            'statuses' => Room::STATUSES,
            'rooms' => $rooms,
        ]);
    }

    public function createGlobal(Request $request): View
    {
        return view('admin.rooms.create', [
            'property' => null,
            'properties' => Property::query()->visibleTo($request->user())->orderBy('name')->get(),
            'facilities' => Room::FACILITY_OPTIONS,
            'statuses' => Room::STATUSES,
        ]);
    }

    public function create(Property $property): View
    {
        return view('admin.rooms.create', [
            'property' => $property,
            'properties' => Property::query()->visibleTo(request()->user())->orderBy('name')->get(),
            'facilities' => Room::FACILITY_OPTIONS,
            'statuses' => Room::STATUSES,
        ]);
    }

    public function storeGlobal(StoreRoomRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $data['facilities'] = $data['facilities'] ?? [];
        $property = Property::findOrFail($data['property_id']);

        abort_unless($request->user()->canAccessProperty($property), 403);

        if ($request->hasFile('photo')) {
            $data['photo_path'] = $request->file('photo')->store('rooms', 'public');
        }
        unset($data['photo'], $data['photos']);

        $room = $property->rooms()->create($data);
        $this->storeGalleryPhotos($request, $room);
        $this->recordRoomCreated($room, $property);

        return redirect()->route('admin.rooms.index')
            ->with('success', 'Kamar berhasil ditambahkan.');
    }

    public function store(StoreRoomRequest $request, Property $property): RedirectResponse
    {
        $data = $request->validated();
        $data['facilities'] = $data['facilities'] ?? [];

        if ($request->hasFile('photo')) {
            $data['photo_path'] = $request->file('photo')->store('rooms', 'public');
        }
        unset($data['photo'], $data['photos']);

        $room = $property->rooms()->create($data);
        $this->storeGalleryPhotos($request, $room);
        $this->recordRoomCreated($room, $property);

        return redirect()->route('admin.properties.rooms.index', $property)
            ->with('success', 'Kamar berhasil ditambahkan.');
    }

    public function editGlobal(Room $room): View
    {
        $room->load(['property', 'photos']);

        return view('admin.rooms.edit', [
            'property' => null,
            'room' => $room,
            'properties' => Property::query()->visibleTo(request()->user())->orderBy('name')->get(),
            'facilities' => Room::FACILITY_OPTIONS,
            'statuses' => Room::STATUSES,
        ]);
    }

    public function edit(Property $property, Room $room): View
    {
        $room->load(['property', 'photos']);

        return view('admin.rooms.edit', [
            'property' => $property,
            'room' => $room,
            'properties' => Property::query()->visibleTo(request()->user())->orderBy('name')->get(),
            'facilities' => Room::FACILITY_OPTIONS,
            'statuses' => Room::STATUSES,
        ]);
    }

    public function updateGlobal(UpdateRoomRequest $request, Room $room): RedirectResponse
    {
        if ($error = $this->roomStatusChangeError($room, $request->string('status')->toString())) {
            return back()->with('error', $error)->withInput();
        }

        abort_unless($request->user()->canAccessProperty((int) $request->validated('property_id')), 403);

        $before = $this->roomSnapshot($room);
        $data = $this->prepareUpdateData($request, $room);
        $room->update($data);
        $this->storeGalleryPhotos($request, $room);
        $this->recordRoomUpdated($room, $before);

        return redirect()->route('admin.rooms.index')
            ->with('success', 'Kamar berhasil diperbarui.');
    }

    public function update(UpdateRoomRequest $request, Property $property, Room $room): RedirectResponse
    {
        if ($error = $this->roomStatusChangeError($room, $request->string('status')->toString())) {
            return back()->with('error', $error)->withInput();
        }

        $before = $this->roomSnapshot($room);
        $data = $this->prepareUpdateData($request, $room);
        $room->update($data);
        $this->storeGalleryPhotos($request, $room);
        $this->recordRoomUpdated($room, $before);

        return redirect()->route('admin.properties.rooms.index', $property)
            ->with('success', 'Kamar berhasil diperbarui.');
    }

    private function prepareUpdateData(UpdateRoomRequest $request, Room $room): array
    {
        $data = $request->validated();
        $data['facilities'] = $data['facilities'] ?? [];

        if ($request->boolean('remove_photo') && $room->photo_path) {
            Storage::disk('public')->delete($room->photo_path);
            $data['photo_path'] = null;
        }

        if ($request->hasFile('photo')) {
            if ($room->photo_path) {
                Storage::disk('public')->delete($room->photo_path);
            }
            $data['photo_path'] = $request->file('photo')->store('rooms', 'public');
        }

        $removeIds = $request->input('remove_photos', []);
        if (is_array($removeIds) && $removeIds !== []) {
            $room->photos()->whereIn('id', $removeIds)->get()->each(function ($photo) {
                Storage::disk('public')->delete($photo->path);
                $photo->delete();
            });
        }

        unset($data['photo'], $data['remove_photo'], $data['photos'], $data['remove_photos']);

        return $data;
    }

    private function storeGalleryPhotos(Request $request, Room $room): void
    {
        if (! $request->hasFile('photos')) {
            return;
        }

        $nextOrder = (int) $room->photos()->max('sort_order') + 1;

        foreach ((array) $request->file('photos') as $file) {
            $room->photos()->create([
                'path' => $file->store('rooms', 'public'),
                'sort_order' => $nextOrder++,
            ]);
        }
    }

    public function updateStatus(Request $request, Room $room): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(Room::STATUSES)],
        ]);

        if ($error = $this->roomStatusChangeError($room, $data['status'])) {
            return back()->with('error', $error);
        }

        $oldStatus = $room->status;
        $room->update(['status' => $data['status']]);
        $room->loadMissing('property');

        if ($oldStatus !== $room->status) {
            AuditLogger::record(
                AuditLog::EVENT_ROOM_STATUS_CHANGED,
                $room,
                "Status kamar {$room->room_number} ({$room->property?->name}) diubah dari {$oldStatus} menjadi {$room->status}.",
                ['status' => $oldStatus],
                ['status' => $room->status],
            );
        }

        return back()->with('success', 'Status kamar berhasil diubah.');
    }

    /**
     * Prevent manual status changes from bypassing an open booking or an
     * active contract that still holds the room.
     */
    private function roomStatusChangeError(Room $room, string $status): ?string
    {
        if ($status === $room->status) {
            return null;
        }

        if ($status !== Room::STATUS_BOOKED && $room->hasOpenBookings()) {
            return 'Kamar masih memiliki booking yang belum selesai. Batalkan booking terlebih dahulu sebelum mengubah status kamar.';
        }

        if ($room->status === Room::STATUS_OCCUPIED
            && $status !== Room::STATUS_OCCUPIED
            && $room->contracts()->where('status', Contract::STATUS_ACTIVE)->exists()) {
            return 'Kamar masih memiliki kontrak aktif. Akhiri kontrak terlebih dahulu.';
        }

        return null;
    }

    public function destroyGlobal(Room $room): RedirectResponse
    {
        if ($room->contracts()->exists()) {
            return back()->with('error', 'Kamar tidak dapat dihapus karena memiliki riwayat kontrak.');
        }

        $this->recordRoomDeleted($room);

        return redirect()->route('admin.rooms.index')
            ->with('success', 'Kamar berhasil dihapus.');
    }

    public function destroy(Property $property, Room $room): RedirectResponse
    {
        if ($room->contracts()->exists()) {
            return back()->with('error', 'Kamar tidak dapat dihapus karena memiliki riwayat kontrak.');
        }

        $this->recordRoomDeleted($room);

        return redirect()->route('admin.properties.rooms.index', $property)
            ->with('success', 'Kamar berhasil dihapus.');
    }

    private function recordRoomCreated(Room $room, Property $property): void
    {
        AuditLogger::record(
            AuditLog::EVENT_ROOM_CREATED,
            $room,
            "Kamar {$room->room_number} ({$property->name}) ditambahkan.",
            [],
            $this->roomSnapshot($room),
        );
    }

    private function recordRoomUpdated(Room $room, array $before): void
    {
        $changes = AuditLogger::diff($before, $this->roomSnapshot($room->fresh()));

        if ($changes['new'] === []) {
            return;
        }

        $room->loadMissing('property');

        AuditLogger::record(
            AuditLog::EVENT_ROOM_UPDATED,
            $room,
            "Kamar {$room->room_number} ({$room->property?->name}) diperbarui.",
            $changes['old'],
            $changes['new'],
        );
    }

    private function recordRoomDeleted(Room $room): void
    {
        $room->loadMissing('property');
        $snapshot = $this->roomSnapshot($room);
        $number = $room->room_number;
        $propertyName = $room->property?->name;

        $room->delete();

        AuditLogger::record(
            AuditLog::EVENT_ROOM_DELETED,
            $room,
            "Kamar {$number} ({$propertyName}) dihapus.",
            $snapshot,
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function roomSnapshot(Room $room): array
    {
        return AuditLogger::snapshot($room, [
            'property_id',
            'room_number',
            'type',
            'price_monthly',
            'facilities',
            'status',
            'photo_path',
        ]);
    }
}
