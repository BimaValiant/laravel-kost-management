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
use App\Services\BookingService;
use App\Services\ContractInvoiceService;
use App\Services\NotificationService;
use App\Services\RoomMoveService;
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
        $visiblePropertyIds = $request->user()->accessiblePropertyIds();

        $contracts = Contract::with(['user', 'room.property'])
            ->when($visiblePropertyIds !== null, fn ($query) => $query->whereHas('room', fn ($roomQuery) => $roomQuery->whereIn('property_id', $visiblePropertyIds)))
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
            'properties' => Property::query()->visibleTo($request->user())->orderBy('name')->get(['id', 'name']),
            'statuses' => Contract::STATUSES,
        ]);
    }

    public function create(Request $request): View
    {
        $visiblePropertyIds = $request->user()->accessiblePropertyIds();

        $booking = $request->filled('booking_id')
            ? Booking::with('room.property')
                ->whereKey($request->integer('booking_id'))
                ->where('status', Booking::STATUS_APPROVED)
                ->when($visiblePropertyIds !== null, fn ($query) => $query->whereHas('room', fn ($roomQuery) => $roomQuery->whereIn('property_id', $visiblePropertyIds)))
                ->first()
            : null;

        $rooms = Room::where('status', Room::STATUS_AVAILABLE)
            ->when($visiblePropertyIds !== null, fn ($query) => $query->whereIn('property_id', $visiblePropertyIds))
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
            ->when($visiblePropertyIds !== null, function ($query) use ($visiblePropertyIds) {
                $query->whereHas('contracts.room', fn ($roomQuery) => $roomQuery->whereIn('property_id', $visiblePropertyIds));
            })
            ->orderBy('name')
            ->get(['id', 'name', 'email', 'phone']);

        return view('admin.contracts.create', [
            'rooms' => $rooms,
            'statuses' => Contract::STATUSES,
            'booking' => $booking,
            'tenants' => $tenants,
        ]);
    }

    public function store(StoreContractRequest $request, BookingService $bookings): RedirectResponse
    {
        $data = $request->validated();

        $createdTenant = null;
        $convertedBooking = null;

        $contract = DB::transaction(function () use ($data, $request, $bookings, &$createdTenant, &$convertedBooking) {
            $booking = null;

            if (! empty($data['booking_id'])) {
                $booking = Booking::whereKey($data['booking_id'])
                    ->lockForUpdate()
                    ->first();

                if (! $booking || ! $booking->isApproved()) {
                    throw ValidationException::withMessages([
                        'booking_id' => 'Booking ini tidak ditemukan atau sudah tidak berstatus disetujui.',
                    ]);
                }

                if ($booking->room_id !== (int) $data['room_id']) {
                    throw ValidationException::withMessages([
                        'room_id' => 'Kamar pada booking tidak sesuai dengan kamar yang dipilih.',
                    ]);
                }

                if (Contract::where('booking_id', $booking->id)->exists()) {
                    throw ValidationException::withMessages([
                        'booking_id' => 'Booking ini sudah pernah dikonversi menjadi kontrak.',
                    ]);
                }
            }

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

            if (! auth()->user()->canAccessProperty($room->property_id)) {
                throw ValidationException::withMessages([
                    'room_id' => 'Anda tidak memiliki akses ke properti kamar ini.',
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
                'booking_id' => $booking?->id,
                'rent_amount' => $room->price_monthly,
                'monthly_rent' => $room->price_monthly,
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

            if ($booking) {
                // A converted booking is final: it can never be approved or
                // turned into another contract again.
                $booking->update([
                    'status' => Booking::STATUS_CONVERTED,
                    'expires_at' => null,
                    'reviewed_at' => $booking->reviewed_at ?? now(),
                ]);

                $convertedBooking = $booking->fresh(['room.property']);
            }

            if ($data['status'] !== Contract::STATUS_ACTIVE) {
                // An ended contract created from a booking should not keep the
                // room locked as booked.
                $bookings->releaseRoom($room->id);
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

        if ($convertedBooking) {
            AuditLogger::record(
                AuditLog::EVENT_BOOKING_CONVERTED,
                $convertedBooking,
                sprintf(
                    'Booking #%d (%s) dikonversi menjadi kontrak #%d untuk kamar %s.',
                    $convertedBooking->id,
                    $convertedBooking->name,
                    $contract->id,
                    $convertedBooking->room->room_number,
                ),
                ['status' => Booking::STATUS_APPROVED],
                [
                    'status' => Booking::STATUS_CONVERTED,
                    'contract_id' => $contract->id,
                    'booking_id' => $convertedBooking->id,
                ],
            );
        }

        return redirect()->route('admin.contracts.index')
            ->with(
                'success',
                $data['status'] === Contract::STATUS_ACTIVE
                    ? 'Penghuni dan kontrak berhasil didaftarkan. Kamar kini berstatus occupied.'
                    : 'Penghuni dan kontrak berhasil didaftarkan.',
            );
    }

    public function edit(Request $request, Contract $contract): View
    {
        $contract->load('priceHistories.changedBy');

        $visiblePropertyIds = $request->user()->accessiblePropertyIds();

        // Kamar saat ini tetap ditampilkan, sedangkan kamar tujuan hanya yang
        // masih tersedia dan berada dalam properti yang dapat diakses.
        $rooms = Room::with('property')
            ->where(function ($query) use ($contract, $visiblePropertyIds) {
                $query->whereKey($contract->room_id)
                    ->orWhere(function ($inner) use ($visiblePropertyIds) {
                        $inner->where('status', Room::STATUS_AVAILABLE)
                            ->when($visiblePropertyIds !== null, fn ($roomQuery) => $roomQuery->whereIn('property_id', $visiblePropertyIds));
                    });
            })
            ->orderBy('room_number')
            ->get();

        return view('admin.contracts.edit', [
            'contract' => $contract,
            'rooms' => $rooms,
            'statuses' => Contract::STATUSES,
        ]);
    }

    public function update(UpdateContractRequest $request, Contract $contract, RoomMoveService $moves): RedirectResponse
    {
        $data = $request->validated();

        $targetRoomId = isset($data['room_id']) ? (int) $data['room_id'] : (int) $contract->room_id;

        // Mengganti kamar berarti memindahkan penghuni: kontrak lama diakhiri
        // dan kontrak baru dibuat, bukan sekadar menimpa room_id.
        if ($targetRoomId !== (int) $contract->room_id) {
            return $this->moveToRoom($request, $contract, $data, $moves);
        }

        unset($data['room_id']);

        $before = $this->contractSnapshot($contract);

        if ($request->hasFile('ktp_photo')) {
            if ($contract->ktp_photo_path) {
                Storage::disk('local')->delete($contract->ktp_photo_path);
            }

            $data['ktp_photo_path'] = $request->file('ktp_photo')->store('ktp', 'local');
        }

        $contract->priceChangeReason = $request->filled('price_change_reason')
            ? (string) $request->input('price_change_reason')
            : null;
        $contract->priceChangeEffectiveDate = $request->filled('effective_date')
            ? now()->parse((string) $request->input('effective_date'))
            : null;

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

    public function end(Contract $contract, ContractInvoiceService $invoices, NotificationService $notifications): RedirectResponse
    {
        if (! $contract->isActive()) {
            return back()->with('error', 'Kontrak ini sudah berakhir.');
        }

        $oldStatus = $contract->status;
        $oldEndDate = $contract->end_date->toDateString();
        $roomStatus = null;
        $invoiceSummary = ['adjusted' => 0, 'voided' => 0, 'skipped' => 0];

        DB::transaction(function () use ($contract, &$roomStatus, &$invoiceSummary, $invoices) {
            // Sesuaikan tagihan sebelum kontrak ditutup agar sisa hari huni
            // dan tagihan bulan berikutnya tidak ikut tertagih.
            $invoiceSummary = $invoices->prepareForEnd($contract, now());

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
        $invoiceChanges = $invoices->lastChanges;

        try {
            $notifications->contractInvoicesChanged(
                $contract,
                'kontrak diakhiri per '.$contract->end_date->translatedFormat('d M Y'),
                $invoiceChanges,
            );
        } catch (\Throwable $exception) {
            // Notifikasi tidak boleh menggagalkan proses checkout yang sudah
            // tersimpan.
            report($exception);
        }

        AuditLogger::record(
            AuditLog::EVENT_CONTRACT_ENDED,
            $contract,
            "Kontrak #{$contract->id} ({$contract->user->name}) diakhiri. Kamar {$contract->room->room_number} berstatus {$roomStatus}.",
            ['status' => $oldStatus, 'end_date' => $oldEndDate],
            [
                'status' => $contract->status,
                'end_date' => $contract->end_date->toDateString(),
                'room_status' => $roomStatus,
                'invoices' => $invoiceSummary,
            ],
        );

        return back()->with(
            'success',
            'Kontrak diakhiri dan kamar kembali tersedia.'.$this->invoiceEndNote($invoiceSummary),
        );
    }

    /**
     * @param  array{adjusted: int, voided: int, skipped: int}  $summary
     */
    private function invoiceEndNote(array $summary): string
    {
        $parts = [];

        if ($summary['adjusted'] > 0) {
            $parts[] = $summary['adjusted'].' tagihan disesuaikan';
        }

        if ($summary['voided'] > 0) {
            $parts[] = $summary['voided'].' tagihan berikutnya di-void';
        }

        if ($summary['skipped'] > 0) {
            $parts[] = $summary['skipped'].' tagihan sudah dibayar (perlu refund manual)';
        }

        return $parts === [] ? '' : ' Tagihan: '.implode(', ', $parts).'.';
    }

    /**
     * Pindahkan kontrak aktif ke kamar lain melalui form edit.
     *
     * @param  array<string, mixed>  $data
     */
    private function moveToRoom(
        UpdateContractRequest $request,
        Contract $contract,
        array $data,
        RoomMoveService $moves,
    ): RedirectResponse {
        if (! $contract->isActive()) {
            return back()->withInput()->with('error', 'Hanya kontrak aktif yang dapat dipindahkan ke kamar lain.');
        }

        $target = Room::with('property')->find($data['room_id']);

        if (! $target) {
            return back()->withInput()->with('error', 'Kamar tujuan tidak ditemukan.');
        }

        if (! $request->user()->canAccessProperty($target->property_id)) {
            return back()->withInput()->with('error', 'Anda tidak memiliki akses ke properti kamar tujuan.');
        }

        $newKtpPath = null;

        if ($request->hasFile('ktp_photo')) {
            $newKtpPath = $request->file('ktp_photo')->store('ktp', 'local');
        }

        try {
            $newContract = $moves->execute(
                source: $contract,
                target: $target,
                moveDate: now(),
                endDate: (string) $data['end_date'],
                monthlyRent: (float) ($data['monthly_rent'] ?? $data['rent_amount'] ?? $target->price_monthly),
                dueDay: (int) $data['due_day'],
                emergencyContact: (string) $data['emergency_contact'],
                ktpPhotoPath: $newKtpPath,
            );
        } catch (ValidationException $e) {
            if ($newKtpPath) {
                Storage::disk('local')->delete($newKtpPath);
            }

            return back()->withInput()->with('error', collect($e->errors())->flatten()->first());
        }

        return redirect()->route('admin.contracts.index')
            ->with('success', sprintf(
                'Penghuni dipindahkan ke kamar %s (%s). Kontrak #%d diakhiri dan kontrak baru #%d aktif.%s',
                $target->room_number,
                $target->property?->name ?? '-',
                $contract->id,
                $newContract->id,
                $moves->invoiceSummaryNote(),
            ));
    }

    /**
     * @return array<string, mixed>
     */
    private function contractSnapshot(Contract $contract): array
    {
        return [
            'user_id' => $contract->user_id,
            'room_id' => $contract->room_id,
            'booking_id' => $contract->booking_id,
            'rent_amount' => $contract->rent_amount,
            'monthly_rent' => $contract->monthly_rent,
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
