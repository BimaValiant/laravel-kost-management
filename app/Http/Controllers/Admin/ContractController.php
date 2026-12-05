<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreContractRequest;
use App\Http\Requests\Admin\UpdateContractRequest;
use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\Contract;
use App\Models\Property;
use App\Models\Room;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ContractController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string) $request->string('search'));
        $status = $request->string('status')->toString();
        $propertyId = $request->integer('property_id');

        $contracts = Contract::with(['user', 'room.property'])
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($inner) use ($search) {
                    $inner->whereHas('user', fn ($q) => $q->where('name', 'like', "%{$search}%")->orWhere('email', 'like', "%{$search}%"))
                        ->orWhereHas('room', fn ($q) => $q->where('room_number', 'like', "%{$search}%"))
                        ->orWhereHas('room.property', fn ($q) => $q->where('name', 'like', "%{$search}%"));
                });
            })
            ->when(in_array($status, Contract::STATUSES, true), fn ($query) => $query->where('status', $status))
            ->when($propertyId, fn ($query) => $query->whereHas('room', fn ($q) => $q->where('property_id', $propertyId)))
            ->latest('start_date')
            ->paginate(20)
            ->withQueryString();

        return view('admin.contracts.index', [
            'contracts' => $contracts,
            'search' => $search,
            'status' => $status,
            'propertyId' => $propertyId,
            'properties' => Property::orderBy('name')->get(['id', 'name']),
            'statuses' => Contract::STATUSES,
        ]);
    }

    public function create(Request $request): View
    {
        $booking = $request->filled('booking_id')
            ? Booking::with('room.property')
                ->whereKey($request->integer('booking_id'))
                ->where('status', Booking::STATUS_APPROVED)
                ->first()
            : null;

        $rooms = Room::where('status', Room::STATUS_AVAILABLE)
            ->with('property')
            ->orderBy('room_number')
            ->get();

        if ($booking && $booking->room && $booking->room->status === Room::STATUS_BOOKED && ! $rooms->contains('id', $booking->room_id)) {
            $rooms->prepend($booking->room);
        }

        // Tenants who registered themselves publicly can be linked to a
        // contract. Exclude tenants that already have an active contract.
        $tenants = User::where('role', User::ROLE_TENANT)
            ->whereDoesntHave('contracts', fn ($query) => $query->where('status', Contract::STATUS_ACTIVE))
            ->orderBy('name')
            ->get(['id', 'name', 'email', 'phone']);

        return view('admin.contracts.create', [
            'rooms' => $rooms,
            'statuses' => Contract::STATUSES,
            'booking' => $booking,
            'tenants' => $tenants,
        ]);
    }

    public function store(StoreContractRequest $request): RedirectResponse
    {
        $data = $request->validated();

        $createdTenant = null;

        $contract = DB::transaction(function () use ($data, $request, &$createdTenant) {
            $booking = ! empty($data['booking_id'])
                ? Booking::whereKey($data['booking_id'])
                    ->where('status', Booking::STATUS_APPROVED)
                    ->lockForUpdate()
                    ->first()
                : null;

            $allowedStatuses = [Room::STATUS_AVAILABLE];
            if ($booking && $booking->room_id === (int) $data['room_id']) {
                $allowedStatuses[] = Room::STATUS_BOOKED;
            }

            $room = Room::whereKey($data['room_id'])
                ->whereIn('status', $allowedStatuses)
                ->lockForUpdate()
                ->first();

            if (! $room) {
                throw ValidationException::withMessages([
                    'room_id' => 'Kamar ini sudah tidak tersedia. Silakan pilih kamar lain.',
                ]);
            }

            if (! empty($data['user_id'])) {
                $user = User::whereKey($data['user_id'])
                    ->where('role', User::ROLE_TENANT)
                    ->lockForUpdate()
                    ->first();

                if (! $user) {
                    throw ValidationException::withMessages([
                        'user_id' => 'Akun penghuni tidak ditemukan atau bukan akun tenant.',
                    ]);
                }

                if ($user->contracts()->where('status', Contract::STATUS_ACTIVE)->exists()) {
                    throw ValidationException::withMessages([
                        'user_id' => 'Penghuni ini masih memiliki kontrak aktif. Akhiri kontrak sebelumnya terlebih dahulu.',
                    ]);
                }

                // Fill the phone number only when the existing account does
                // not have one yet; never overwrite the tenant's own profile.
                if (! empty($data['phone']) && blank($user->phone)) {
                    $user->update(['phone' => $data['phone']]);
                }
            } else {
                $user = User::create([
                    'name' => $data['name'],
                    'email' => $data['email'],
                    'phone' => $data['phone'] ?? null,
                    'password' => $data['password'],
                    'role' => User::ROLE_TENANT,
                    'email_verified_at' => now(),
                ]);

                $createdTenant = $user;
            }

            $ktpPath = $request->file('ktp_photo')->store('ktp', 'local');

            $contract = Contract::create([
                'user_id' => $user->id,
                'room_id' => $room->id,
                'rent_amount' => $room->price_monthly,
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

            return $contract;
        });

        $contract->loadMissing('user', 'room');

        if ($createdTenant) {
            AuditLogger::record(
                AuditLog::EVENT_TENANT_CREATED,
                $createdTenant,
                "Penghuni {$createdTenant->name} ({$createdTenant->email}) ditambahkan melalui pendaftaran kontrak.",
                [],
                AuditLogger::snapshot($createdTenant, ['name', 'email', 'phone', 'role']),
            );
        }

        AuditLogger::record(
            AuditLog::EVENT_CONTRACT_CREATED,
            $contract,
            "Kontrak #{$contract->id} untuk {$contract->user->name} dibuat.",
            [],
            $this->contractSnapshot($contract),
        );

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
        $before = $this->contractSnapshot($contract);

        if ($request->hasFile('ktp_photo')) {
            if ($contract->ktp_photo_path) {
                Storage::disk('local')->delete($contract->ktp_photo_path);
            }

            $data['ktp_photo_path'] = $request->file('ktp_photo')->store('ktp', 'local');
        }

        $contract->update($data);
        $contract->loadMissing('user');

        $changes = $this->changedValues($before, $this->contractSnapshot($contract->fresh()));

        AuditLogger::record(
            AuditLog::EVENT_CONTRACT_UPDATED,
            $contract,
            "Kontrak #{$contract->id} untuk {$contract->user->name} diperbarui.",
            $changes['old'],
            $changes['new'],
        );

        return redirect()->route('admin.contracts.index')
            ->with('success', 'Kontrak berhasil diperbarui.');
    }

    public function extend(Request $request, Contract $contract): RedirectResponse
    {
        if (! $contract->isActive()) {
            return back()->with('error', 'Hanya kontrak aktif yang dapat diperpanjang.');
        }

        $data = $request->validate([
            'duration' => ['required', 'in:1_month,3_months,6_months,1_year'],
        ]);

        $currentEnd = $contract->end_date->copy();
        $durationLabel = match ($data['duration']) {
            '1_month' => '+1 bulan',
            '3_months' => '+3 bulan',
            '6_months' => '+6 bulan',
            '1_year' => '+1 tahun',
        };
        $newEnd = match ($data['duration']) {
            '1_month' => $currentEnd->addMonth(),
            '3_months' => $currentEnd->addMonths(3),
            '6_months' => $currentEnd->addMonths(6),
            '1_year' => $currentEnd->addYear(),
        };

        $oldEndDate = $contract->end_date->toDateString();
        $contract->update(['end_date' => $newEnd->toDateString()]);
        $contract->loadMissing('user');

        AuditLogger::record(
            AuditLog::EVENT_CONTRACT_EXTENDED,
            $contract,
            "Masa sewa kontrak #{$contract->id} ({$contract->user->name}) diperpanjang {$durationLabel} hingga {$newEnd->translatedFormat('d M Y')}.",
            ['end_date' => $oldEndDate],
            ['end_date' => $newEnd->toDateString(), 'duration' => $data['duration']],
        );

        return back()->with('success', 'Masa sewa berhasil diperpanjang hingga '.$newEnd->translatedFormat('d M Y').'.');
    }

    public function end(Contract $contract): RedirectResponse
    {
        if (! $contract->isActive()) {
            return back()->with('error', 'Kontrak ini sudah berakhir.');
        }

        $oldStatus = $contract->status;
        $oldEndDate = $contract->end_date->toDateString();
        $roomStatus = null;

        DB::transaction(function () use ($contract, &$roomStatus) {
            $contract->update([
                'status' => Contract::STATUS_ENDED,
                'end_date' => now()->toDateString(),
            ]);

            $room = $contract->room;

            if (! Contract::where('room_id', $room->id)
                ->where('status', Contract::STATUS_ACTIVE)
                ->exists()) {
                $room->update(['status' => Room::STATUS_AVAILABLE]);
            }

            $roomStatus = $room->status;
        });

        $contract->refresh()->loadMissing('user', 'room');

        AuditLogger::record(
            AuditLog::EVENT_CONTRACT_ENDED,
            $contract,
            "Kontrak #{$contract->id} ({$contract->user->name}) diakhiri. Kamar {$contract->room->room_number} berstatus {$roomStatus}.",
            ['status' => $oldStatus, 'end_date' => $oldEndDate],
            ['status' => $contract->status, 'end_date' => $contract->end_date->toDateString(), 'room_status' => $roomStatus],
        );

        return back()->with('success', 'Kontrak diakhiri dan kamar kembali tersedia.');
    }

    /**
     * @return array<string, mixed>
     */
    private function contractSnapshot(Contract $contract): array
    {
        return [
            'user_id' => $contract->user_id,
            'room_id' => $contract->room_id,
            'rent_amount' => $contract->rent_amount,
            'start_date' => $contract->start_date?->toDateString(),
            'end_date' => $contract->end_date?->toDateString(),
            'due_day' => $contract->due_day,
            'emergency_contact' => $contract->emergency_contact,
            'ktp_photo_path' => $contract->ktp_photo_path,
            'status' => $contract->status,
        ];
    }

    /**
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     * @return array{old: array<string, mixed>, new: array<string, mixed>}
     */
    private function changedValues(array $before, array $after): array
    {
        $old = [];
        $new = [];

        foreach ($after as $key => $value) {
            $previous = $before[$key] ?? null;

            if ($previous != $value) {
                $old[$key] = $previous;
                $new[$key] = $value;
            }
        }

        return ['old' => $old, 'new' => $new];
    }
}
