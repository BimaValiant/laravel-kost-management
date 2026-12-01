<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreContractRequest;
use App\Http\Requests\Admin\UpdateContractRequest;
use App\Models\Contract;
use App\Models\Room;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ContractController extends Controller
{
    public function index(): View
    {
        return view('admin.contracts.index', [
            'contracts' => Contract::with(['user', 'room.property'])
                ->latest('start_date')
                ->paginate(20),
        ]);
    }

    public function create(): View
    {
        return view('admin.contracts.create', [
            'rooms' => Room::where('status', Room::STATUS_AVAILABLE)
                ->with('property')
                ->orderBy('room_number')
                ->get(),
            'statuses' => Contract::STATUSES,
        ]);
    }

    public function store(StoreContractRequest $request): RedirectResponse
    {
        $data = $request->validated();

        DB::transaction(function () use ($data, $request) {
            $room = Room::whereKey($data['room_id'])
                ->where('status', Room::STATUS_AVAILABLE)
                ->lockForUpdate()
                ->first();

            if (! $room) {
                throw ValidationException::withMessages([
                    'room_id' => 'Kamar ini sudah tidak tersedia. Silakan pilih kamar lain.',
                ]);
            }

            $ktpPath = $request->file('ktp_photo')->store('ktp', 'local');

            $user = User::create([
                'name' => $data['name'],
                'email' => $data['email'],
                'phone' => $data['phone'] ?? null,
                'password' => $data['password'],
                'role' => User::ROLE_TENANT,
                'email_verified_at' => now(),
            ]);

            Contract::create([
                'user_id' => $user->id,
                'room_id' => $room->id,
                'start_date' => $data['start_date'],
                'end_date' => $data['end_date'],
                'due_day' => $data['due_day'],
                'ktp_photo_path' => $ktpPath,
                'emergency_contact' => $data['emergency_contact'],
                'status' => $data['status'],
            ]);

            if ($data['status'] === Contract::STATUS_ACTIVE) {
                $room->update(['status' => Room::STATUS_OCCUPIED]);
            }
        });

        return redirect()->route('admin.contracts.index')
            ->with('success', 'Penghuni dan kontrak berhasil didaftarkan. Kamar kini berstatus occupied.');
    }

    public function edit(Contract $contract): View
    {
        return view('admin.contracts.edit', [
            'contract' => $contract,
            'rooms' => Room::with('property')->orderBy('room_number')->get(),
            'statuses' => Contract::STATUSES,
        ]);
    }

    public function update(UpdateContractRequest $request, Contract $contract): RedirectResponse
    {
        $data = $request->validated();

        DB::transaction(function () use ($data, $contract, $request) {
            $oldRoom = $contract->room;
            $newRoom = Room::whereKey($data['room_id'])->lockForUpdate()->firstOrFail();

            if ($newRoom->id !== $oldRoom->id && $newRoom->status !== Room::STATUS_AVAILABLE) {
                throw ValidationException::withMessages([
                    'room_id' => 'Kamar tujuan tidak tersedia. Pilih kamar berstatus available.',
                ]);
            }

            if ($request->hasFile('ktp_photo')) {
                if ($contract->ktp_photo_path) {
                    Storage::disk('local')->delete($contract->ktp_photo_path);
                }

                $data['ktp_photo_path'] = $request->file('ktp_photo')->store('ktp', 'local');
            }

            $contract->update($data);

            if ($newRoom->id !== $oldRoom->id && $data['status'] === Contract::STATUS_ACTIVE) {
                $oldRoom->update(['status' => Room::STATUS_AVAILABLE]);
            }

            if ($data['status'] === Contract::STATUS_ACTIVE) {
                $newRoom->update(['status' => Room::STATUS_OCCUPIED]);
            } elseif (! Contract::where('room_id', $newRoom->id)
                ->where('status', Contract::STATUS_ACTIVE)
                ->exists()) {
                $newRoom->update(['status' => Room::STATUS_AVAILABLE]);
            }
        });

        return redirect()->route('admin.contracts.index')
            ->with('success', 'Kontrak berhasil diperbarui.');
    }

    public function end(Contract $contract): RedirectResponse
    {
        DB::transaction(function () use ($contract) {
            $contract->update(['status' => Contract::STATUS_ENDED]);

            $room = $contract->room;

            if (! Contract::where('room_id', $room->id)
                ->where('status', Contract::STATUS_ACTIVE)
                ->exists()) {
                $room->update(['status' => Room::STATUS_AVAILABLE]);
            }
        });

        return back()->with('success', 'Kontrak diakhiri dan kamar kembali tersedia.');
    }
}
