<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Http\Requests\Tenant\StoreTenantRequestRequest;
use App\Models\Contract;
use App\Models\Room;
use App\Models\TenantRequest;
use App\Services\AuditLogger;
use App\Services\NotificationService;
use Illuminate\Http\RedirectResponse;

class TenantRequestController extends Controller
{
    public function store(StoreTenantRequestRequest $request, NotificationService $notifications): RedirectResponse
    {
        $user = $request->user();

        $contract = $user->contracts()
            ->where('status', Contract::STATUS_ACTIVE)
            ->latest('start_date')
            ->first();

        if (! $contract) {
            return back()->with('error', 'Anda belum memiliki kontrak aktif, sehingga permintaan belum dapat diajukan.');
        }

        $type = (string) $request->validated('type');

        $alreadyPending = $user->tenantRequests()
            ->where('type', $type)
            ->where('status', TenantRequest::STATUS_PENDING)
            ->exists();

        if ($alreadyPending) {
            return back()->with('error', 'Anda masih memiliki permintaan '.($type === TenantRequest::TYPE_EXTENSION ? 'perpanjangan sewa' : 'pindah kamar').' yang menunggu diproses.');
        }

        $data = [
            'contract_id' => $contract->id,
            'type' => $type,
            'status' => TenantRequest::STATUS_PENDING,
            'reason' => $request->validated('reason'),
        ];

        if ($type === TenantRequest::TYPE_EXTENSION) {
            $months = (int) $request->validated('duration_months');
            $data['duration_months'] = $months;
            $data['requested_end_date'] = $contract->end_date->copy()->addMonthsNoOverflow($months)->toDateString();
        }

        if ($type === TenantRequest::TYPE_MOVE) {
            $room = Room::with('property')->findOrFail((int) $request->validated('preferred_room_id'));

            if ($room->id === $contract->room_id) {
                return back()->withInput()->with('error', 'Kamar tujuan harus berbeda dari kamar Anda saat ini.');
            }

            if (! $room->isAvailable()) {
                return back()->withInput()->with('error', 'Kamar tujuan sedang tidak tersedia. Silakan pilih kamar lain.');
            }

            $data['preferred_room_id'] = $room->id;
        }

        $tenantRequest = $user->tenantRequests()->create($data);

        AuditLogger::record(
            'tenant_request.created',
            $tenantRequest,
            "Permintaan {$tenantRequest->typeLabel()} diajukan oleh {$user->name}.",
            [],
            [
                'type' => $tenantRequest->type,
                'status' => $tenantRequest->status,
                'contract_id' => $tenantRequest->contract_id,
                'duration_months' => $tenantRequest->duration_months,
                'preferred_room_id' => $tenantRequest->preferred_room_id,
            ],
        );

        $notifications->tenantRequestCreated($tenantRequest);

        return redirect()->route('tenant.contracts.index')
            ->with('success', 'Permintaan '.strtolower($tenantRequest->typeLabel()).' berhasil dikirim. Admin akan meninjau permintaan Anda.');
    }
}
