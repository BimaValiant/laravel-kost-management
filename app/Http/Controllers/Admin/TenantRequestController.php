<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\TenantRequest;
use App\Services\AuditLogger;
use App\Services\NotificationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class TenantRequestController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string) $request->string('search'));
        $status = $request->string('status')->toString();
        $type = $request->string('type')->toString();
        $visiblePropertyIds = $request->user()->accessiblePropertyIds();

        $requests = TenantRequest::with(['user', 'contract.room.property', 'preferredRoom.property', 'reviewer'])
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

    public function update(Request $request, TenantRequest $tenantRequest, NotificationService $notifications): RedirectResponse
    {
        if (! $tenantRequest->isPending()) {
            return back()->with('error', 'Permintaan ini sudah diproses sebelumnya.');
        }

        $data = $request->validate([
            'status' => ['required', Rule::in([TenantRequest::STATUS_APPROVED, TenantRequest::STATUS_REJECTED])],
            'admin_note' => ['nullable', 'string', 'max:1000'],
        ]);

        $old = ['status' => $tenantRequest->status];

        $tenantRequest->status = $data['status'];
        $tenantRequest->admin_note = $data['admin_note'] ?? null;
        $tenantRequest->reviewed_by = auth()->id();
        $tenantRequest->reviewed_at = now();
        $tenantRequest->save();

        $extended = false;

        if ($tenantRequest->status === TenantRequest::STATUS_APPROVED
            && $tenantRequest->isExtension()
            && $tenantRequest->contract
            && $tenantRequest->contract->isActive()
            && $tenantRequest->requested_end_date
            && $tenantRequest->requested_end_date->gt($tenantRequest->contract->end_date)) {
            $oldEndDate = $tenantRequest->contract->end_date->toDateString();
            $tenantRequest->contract->update([
                'end_date' => $tenantRequest->requested_end_date->toDateString(),
            ]);

            AuditLogger::record(
                AuditLog::EVENT_CONTRACT_EXTENDED,
                $tenantRequest->contract,
                "Kontrak #{$tenantRequest->contract->id} diperpanjang melalui permintaan penghuni hingga {$tenantRequest->requested_end_date->translatedFormat('d M Y')}.",
                ['end_date' => $oldEndDate],
                ['end_date' => $tenantRequest->requested_end_date->toDateString(), 'tenant_request_id' => $tenantRequest->id],
            );

            $extended = true;
        }

        AuditLogger::record(
            'tenant_request.updated',
            $tenantRequest,
            "Permintaan {$tenantRequest->typeLabel()} dari {$tenantRequest->user->name} ditandai {$tenantRequest->statusLabel()}.",
            $old,
            [
                'status' => $tenantRequest->status,
                'admin_note' => $tenantRequest->admin_note,
                'extended_contract' => $extended,
            ],
        );

        $notifications->tenantRequestUpdated($tenantRequest);

        $message = $tenantRequest->status === TenantRequest::STATUS_APPROVED
            ? ($extended
                ? 'Permintaan disetujui dan masa sewa telah diperpanjang otomatis.'
                : 'Permintaan disetujui. Untuk pindah kamar, proses perpindahan dilakukan melalui menu Kontrak.')
            : 'Permintaan berhasil ditolak.';

        return back()->with('success', $message);
    }
}
