<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\Contract;
use App\Models\Room;
use App\Services\ContractPdfService;
use Illuminate\Http\Response;
use Illuminate\View\View;

class ContractController extends Controller
{
    public function index(): View
    {
        $user = auth()->user();

        $contracts = $user->contracts()
            ->with('room.property')
            ->orderByRaw('case when status = ? then 0 else 1 end', [Contract::STATUS_ACTIVE])
            ->orderByDesc('start_date')
            ->get();

        $activeContract = $contracts->firstWhere('status', Contract::STATUS_ACTIVE);

        $requests = $user->tenantRequests()
            ->with(['contract.room.property', 'preferredRoom.property', 'newContract.room.property', 'reviewer'])
            ->limit(20)
            ->get();

        $availableRooms = Room::with('property')
            ->where('status', Room::STATUS_AVAILABLE)
            ->when($activeContract, fn ($query) => $query->whereKeyNot($activeContract->room_id))
            ->orderBy('room_number')
            ->get();

        return view('tenant.contracts.index', [
            'contracts' => $contracts,
            'activeContract' => $activeContract,
            'requests' => $requests,
            'availableRooms' => $availableRooms,
        ]);
    }

    public function pdf(Contract $contract, ContractPdfService $pdf): Response
    {
        $contract = Contract::whereKey($contract->id)
            ->where('user_id', auth()->id())
            ->with('user', 'room.property')
            ->firstOrFail();

        return response($pdf->render($contract), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="kontrak-'.$contract->id.'.pdf"',
        ]);
    }
}
