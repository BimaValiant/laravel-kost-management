<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Contract;
use App\Models\TenantRequest;
use App\Services\AuditLogger;
use App\Services\NotificationService;
use App\Services\RoomMoveService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class TenantRequestController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string) $request->string('search'));
        $status = $request->string('status')->toString();
        $type = $request->string('type')->toString();
        $visiblePropertyIds = $request->user()->accessiblePropertyIds();

        $requests = TenantRequest::with(['user', 'contract.room.property', 'preferredRoom.property', 'newContract.room.property', 'reviewer'])
            ->when($visiblePropertyIds !== null, function ($query) use ($visiblePropertyIds) {
                $query->where(function ($inner) use ($visiblePropertyIds) {
                    $inner->whereHas('contract.room', fn ($roomQuery) => $roomQuery->whereIn('property_id', $visiblePropertyIds))
                        ->orWhereHas('preferredRoom', fn ($roomQuery) => $roomQuery->whereIn('property_id', $visiblePropertyIds));
                });
            })
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($inner) use ($search) {
                    $inner->whereHas('user', fn ($q) => $q->where('name', 'like', "%{$search}%")->orWhere('email', 'like', "%{$search}%"))
                        ->orWhereHas('contract.room', fn ($q) => $q->where('room_number', 'like', "%{$search}%"))
                        ->orWhereHas('contract.room.property', fn ($q) => $q->where('name', 'like', "%{$search}%"));
                });
            })
            ->when(in_array($status, TenantRequest::STATUSES, true), fn ($query) => $query->where('status', $status))
            ->when(in_array($type, TenantRequest::TYPES, true), fn ($query) => $query->where('type', $type))
            ->latest()
            ->paginate(20)
            ->withQueryString();

        return view('admin.requests.index', [
            'requests' => $requests,
            'search' => $search,
            'status' => $status,
            'type' => $type,
        ]);
    }

    public function update(
        Request $request,
        TenantRequest $tenantRequest,
        NotificationService $notifications,
        RoomMoveService $moves,
    ): RedirectResponse {
        if (! $tenantRequest->isPending()) {
            return back()->with('error', 'Permintaan ini sudah diproses sebelumnya.');
        }

        $data = $request->validate([
            'status' => ['required', Rule::in([TenantRequest::STATUS_APPROVED, TenantRequest::STATUS_REJECTED])],
            'admin_note' => ['nullable', 'string', 'max:1000'],
        ]);

        $old = ['status' => $tenantRequest->status];
        $extended = false;

        try {
            DB::transaction(function () use ($tenantRequest, $data, $moves, &$extended) {
                $locked = TenantRequest::query()
                    ->whereKey($tenantRequest->getKey())
                    ->lockForUpdate()
                    ->firstOrFail();

                if (! $locked->isPending()) {
                    throw ValidationException::withMessages([
                        'status' => 'Permintaan ini sudah diproses sebelumnya.',
                    ]);
                }

                $locked->status = $data['status'];
                $locked->admin_note = $data['admin_note'] ?? null;
                $locked->reviewed_by = auth()->id();
                $locked->reviewed_at = now();

                // Pindah kamar dieksekusi otomatis: kontrak lama ditutup,
                // kontrak baru dibuat, dan status kamar diperbarui.
                if ($locked->status === TenantRequest::STATUS_APPROVED && $locked->isMove()) {
                    $newContract = $this->executeMove($locked, $moves);
                    $locked->new_contract_id = $newContract->id;
                }

                $locked->save();

                if ($locked->status === TenantRequest::STATUS_APPROVED && $locked->isExtension()) {
                    if (! $locked->contract || ! $locked->contract->isActive()) {
                        throw ValidationException::withMessages([
                            'status' => 'Kontrak asal permintaan ini sudah tidak aktif. Tolak permintaan atau buat kontrak baru terlebih dahulu.',
                        ]);
                    }

                    if ($locked->requested_end_date && $locked->requested_end_date->gt($locked->contract->end_date)) {
                        $oldEndDate = $locked->contract->end_date->toDateString();
                        $locked->contract->update([
                            'end_date' => $locked->requested_end_date->toDateString(),
                        ]);

                        AuditLogger::record(
                            AuditLog::EVENT_CONTRACT_EXTENDED,
                            $locked->contract,
                            "Kontrak #{$locked->contract->id} diperpanjang melalui permintaan penghuni hingga {$locked->requested_end_date->translatedFormat('d M Y')}.",
                            ['end_date' => $oldEndDate],
                            ['end_date' => $locked->requested_end_date->toDateString(), 'tenant_request_id' => $locked->id],
                        );

                        $extended = true;
                    }
                }
            });
        } catch (ValidationException $e) {
            return back()->with('error', collect($e->errors())->flatten()->first());
        }

        $tenantRequest->refresh()->loadMissing([
            'user',
            'contract.room.property',
            'preferredRoom.property',
            'newContract.room.property',
        ]);

        AuditLogger::record(
            'tenant_request.updated',
            $tenantRequest,
            "Permintaan {$tenantRequest->typeLabel()} dari {$tenantRequest->user->name} ditandai {$tenantRequest->statusLabel()}.",
            $old,
            [
                'status' => $tenantRequest->status,
                'admin_note' => $tenantRequest->admin_note,
                'extended_contract' => $extended,
                'new_contract_id' => $tenantRequest->new_contract_id,
            ],
        );

        $notifications->tenantRequestUpdated($tenantRequest);

        if ($tenantRequest->status !== TenantRequest::STATUS_APPROVED) {
            $message = 'Permintaan berhasil ditolak.';
        } elseif ($tenantRequest->hasExecutedMove() && $tenantRequest->newContract) {
            $message = sprintf(
                'Permintaan pindah kamar disetujui. Kontrak baru #%d dibuat untuk kamar %s; kamar lama kembali tersedia.%s',
                $tenantRequest->newContract->id,
                $tenantRequest->newContract->room?->room_number ?? '-',
                $moves->invoiceSummaryNote(),
            );
        } elseif ($extended) {
            $message = 'Permintaan disetujui dan masa sewa telah diperpanjang otomatis.';
        } else {
            $message = 'Permintaan disetujui.';
        }

        return back()->with('success', $message);
    }

    /**
     * Validasi kamar tujuan lalu jalankan perpindahan kamar.
     */
    private function executeMove(TenantRequest $tenantRequest, RoomMoveService $moves): Contract
    {
        $target = $tenantRequest->preferredRoom()->lockForUpdate()->first();

        if (! $target) {
            throw ValidationException::withMessages([
                'preferred_room_id' => 'Kamar tujuan permintaan ini sudah tidak tersedia. Minta penghuni memilih kamar lain.',
            ]);
        }

        if (! auth()->user()->canAccessProperty($target->property_id)) {
            throw ValidationException::withMessages([
                'preferred_room_id' => 'Anda tidak memiliki akses ke properti kamar tujuan.',
            ]);
        }

        $source = $tenantRequest->contract;

        if (! $source) {
            throw ValidationException::withMessages([
                'contract_id' => 'Kontrak asal permintaan ini tidak ditemukan.',
            ]);
        }

        return $moves->execute(
            source: $source,
            target: $target,
            moveDate: now(),
            endDate: $source->end_date->toDateString(),
            tenantRequest: $tenantRequest,
        );
    }
}
